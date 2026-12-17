import test from 'node:test'
import assert from 'node:assert/strict'
import { resourceAmount, nextRefreshDelay, remainingUnits } from '../../resources/nc/state.ts'

test('自然增长停在仓储上限，运输超仓资源保持不变', () => {
  assert.equal(resourceAmount({ amount: 90, rate: 2, capacity: 100 }, 30), 100)
  assert.equal(resourceAmount({ amount: 120, rate: 2, capacity: 100 }, 30), 120)
})
test('负产量不低于零，负时间差不增加资源，能源快照保留负数', () => {
  assert.equal(resourceAmount({ amount: 10, rate: -2, capacity: 100 }, 30), 0)
  assert.equal(resourceAmount({ amount: 10, rate: 2, capacity: 100 }, -30), 10)
  assert.equal(resourceAmount({ amount: -10, rate: 0, capacity: null }, 30), -10)
})
test('校准由最早完成事件触发，并扣除快照在缓存中经过的时间', () => {
  assert.equal(nextRefreshDelay([null, 120, 110], 100, 4000), 6250)
  assert.equal(nextRefreshDelay([110], 100, 20000), 100)
})
test('已到期或空队列不触发无限请求', () => {
  assert.equal(nextRefreshDelay([null, 99, 100], 100, 0), null)
  assert.equal(nextRefreshDelay([], 100, 0), null)
})

test('连续单位生产在本地递减数量，未开始的批次保持原数量', () => {
  const item = { amount: 10, active: true, nextUnitAt: 101, secondsPerUnit: 1 }
  assert.equal(remainingUnits(item, 100), 10)
  assert.equal(remainingUnits(item, 101), 9)
  assert.equal(remainingUnits(item, 105), 5)
  assert.equal(remainingUnits(item, 120), 0)
  assert.equal(remainingUnits({ ...item, active: false }, 120), 10)
})
