import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const root = new URL('../../', import.meta.url)
const read = path => readFileSync(new URL(path, root), 'utf8')
const locales = ['en', 'it', 'nl', 'fr', 'zh-CN', 'zh-TW']
const keys = locale => [...read('resources/lang/' + locale + '/nc.php').matchAll(/^    '([^']+)' =>/gm)].map(match => match[1]).sort()
test('六种语言键一致，客户端使用的文案均有定义', () => {
  const reference = keys('en')
  for (const locale of locales) {
    assert.deepEqual(keys(locale), reference, locale)
    assert.equal(new Set(keys(locale)).size, keys(locale).length, locale + ': duplicate key')
  }
  const literals = ['resources/nc/App.tsx', 'resources/nc/api.ts', 'resources/nc/components.tsx']
    .flatMap(path => [...read(path).matchAll(/\bt\('([^']+)'\)/g)].map(match => match[1]))
  for (const key of literals) assert.ok(reference.includes(key), key)
})
test('资源和设施专名复用项目语言资源', () => {
  for (const locale of locales) {
    const catalog = read('resources/lang/' + locale + '/nc.php')
    for (const key of ['metal', 'crystal', 'deuterium', 'depot', 'jumpGate', 'phalanx']) {
      assert.match(catalog, new RegExp("'" + key + "' => __\\('t_"))
    }
  }
})
