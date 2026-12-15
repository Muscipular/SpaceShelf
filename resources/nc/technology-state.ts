import type { TechnologyObject } from './types'

export interface TechnologyNode { object: TechnologyObject; required: number | null; children: TechnologyNode[] }

/** 每条依赖保留自己的等级要求，共用节点可在多个分支出现。 */
export function technologyTree(objects: Record<number, TechnologyObject>, id: number, required: number | null = null, ancestors = new Set<number>()): TechnologyNode {
  const object = objects[id]
  if (!object || ancestors.has(id)) throw new Error('Invalid technology dependency')
  const path = new Set(ancestors).add(id)
  return { object, required, children: object.requirements.map(item => technologyTree(objects, item.id, item.level, path)) }
}

/** 只判断直接科技前置，不冒充资源、队列、职业或天体的最终建造资格。 */
export function directRequirementsMet(object: TechnologyObject, objects: Record<number, TechnologyObject>): boolean {
  return object.requirements.every(required => (objects[required.id]?.level ?? -1) >= required.level)
}
