import test from 'node:test'
import assert from 'node:assert/strict'

globalThis.window = {
  __NC__: { csrf: 'test-token', locale: 'zh-CN', messages: { failed: '失败', networkError: '结果未知' } },
  setTimeout, clearTimeout,
}
globalThis.location = { origin: 'https://game.example', search: '' }
const { request, getState, safeReturn, ApiError, boot } = await import('../../resources/nc/api.ts')

test('接口携带会话与 CSRF，状态刷新更新令牌', async () => {
  globalThis.fetch = async (url, options) => {
    assert.equal(options.credentials, 'same-origin')
    assert.equal(options.headers['X-CSRF-TOKEN'], 'test-token')
    assert.match(url, /planet_id=42/)
    return new Response(JSON.stringify({ data: { csrf: 'new-token', planet: { id: 42 } } }), { status: 200 })
  }
  const state = await getState(42, 'buildings', new AbortController().signal)
  assert.equal(state.planet.id, 42)
  assert.equal(boot.csrf, 'new-token')
})
test('写请求的网络异常不会自动重试', async () => {
  let calls = 0
  globalThis.fetch = async () => { calls++; throw new TypeError('offline') }
  await assert.rejects(request('/nc/api/actions/upgrade', { method: 'POST', body: '{}' }), error => error instanceof ApiError && error.status === 0)
  assert.equal(calls, 1)
})
test('业务失败保留状态码和字段错误，不误判成功', async () => {
  globalThis.fetch = async () => new Response(JSON.stringify({ errors: { action: ['资源不足'] } }), { status: 422 })
  await assert.rejects(request('/nc/api/actions/upgrade', { method: 'POST' }), error => error.status === 422 && error.message === '资源不足')
})
test('登录失效的 HTML 页面不能当作 JSON 操作成功', async () => {
  globalThis.fetch = async () => new Response('<html>login</html>', { status: 200 })
  await assert.rejects(request('/nc/api/state'), error => error instanceof ApiError)
})
test('取消旧星球请求保留取消信号', async () => {
  const controller = new AbortController()
  controller.abort()
  globalThis.fetch = async (_, options) => {
    assert.equal(options.signal.aborted, true)
    throw new DOMException('Aborted', 'AbortError')
  }
  await assert.rejects(request('/nc/api/state', { signal: controller.signal }), error => error.name === 'AbortError')
})
test('登录返回地址仅允许本站已知页面', () => {
  for (const value of ['https://evil.example/nc', '//evil.example/nc', '/nc/api/actions/jump', '/nc/login']) {
    location.search = '?return=' + encodeURIComponent(value)
    assert.equal(safeReturn(), '/nc')
  }
  location.search = '?return=' + encodeURIComponent('/nc/buildings?planet=2')
  assert.equal(safeReturn(), '/nc/buildings?planet=2')
})

test('其他标签页更换账号或语言时丢弃快照并重新载入', async () => {
  boot.user = { id: 1, name: 'first' }
  let reloads = 0
  location.reload = () => { reloads++ }
  globalThis.fetch = async () => new Response(JSON.stringify({ data: { userId: 2, locale: 'zh-CN', csrf: 'other-token' } }), { status: 200 })
  await assert.rejects(getState(42, 'overview', new AbortController().signal), error => error.status === 409)
  assert.equal(reloads, 1)
  assert.notEqual(boot.csrf, 'other-token')
  globalThis.fetch = async () => new Response(JSON.stringify({ data: { userId: 1, locale: 'en', csrf: 'other-token' } }), { status: 200 })
  await assert.rejects(getState(42, 'overview', new AbortController().signal), error => error.status === 409)
  assert.equal(reloads, 2)
})

test('旧账号页面收到会话冲突后回到新账号入口，不重发写请求', async () => {
  let destination = ''
  location.replace = path => { destination = path }
  globalThis.fetch = async (_, options) => {
    assert.equal(options.headers['X-NC-User'], String(boot.user.id))
    return new Response(JSON.stringify({ code: 'session_changed', message: '会话变化' }), { status: 409 })
  }
  await assert.rejects(request('/nc/api/actions/upgrade', { method: 'POST', body: '{}' }), error => error.status === 409)
  assert.equal(destination, '/nc')
})
