import { useQuery } from '@tanstack/react-query'
import { boot, request } from './api'

export const messageKey = ['nc', boot.user?.id, boot.locale, 'messages']
export const messageRead = async <T,>(path: string, signal?: AbortSignal) => (await request<{ data: T }>('/nc/api/messages' + path, { signal })).data
export interface MessageCategory { key: string; title: string; total: number; unread: number; subcategories: Omit<MessageCategory, 'subcategories'>[] }
export interface MessageMetadata { total: number; unread: number; perPage: number; categories: MessageCategory[] }
export interface MessageRow { allianceTab?: string | null; id: number; subject: string; from: string; createdAt: number | null; unread: boolean; category: string; sub: string }
export interface MessageBriefData { canSimulate: boolean; body: MessageNode[]; groups: { label: string; value: ReportValue; parts?: (number | null)[] }[][]; incomplete: boolean }
export interface MessageList { items: (MessageRow & { brief: MessageBriefData })[]; page: number; pages: number; total: number; perPage: number }
export interface MessageNode { text?: string; tag?: string; children?: MessageNode[]; colspan?: number; target?: { galaxy: number; system: number } }
export type ReportValue = string | number | boolean | null
export interface ReportSection { title: string; missing?: boolean; values?: { label: string; value: ReportValue }[]; columns?: string[]; rows?: ReportValue[][] }
export interface Report { kind: 'espionage' | 'battle' | 'missile'; target: { galaxy: number; system: number; position: number; type: number } | null; tabs: { id: string; title: string; sections: ReportSection[] }[] }
export interface MessageDetail extends MessageRow { body: MessageNode[]; report: Report | null; incomplete: boolean; previousId: number | null; nextId: number | null }
export function useMessageMetadata() {
  return useQuery({ queryKey: [...messageKey, 'metadata'], queryFn: ({ signal }) => messageRead<MessageMetadata>('/metadata', signal), refetchInterval: () => document.hidden ? false : 30000 })
}
