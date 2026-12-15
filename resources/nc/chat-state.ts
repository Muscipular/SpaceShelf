import { useQuery } from '@tanstack/react-query'
import { boot, request } from './api'

export const chatKey = ['nc', boot.user?.id, boot.locale, 'chat']
export type Channel = 'public' | 'alliance' | 'direct'
export interface ChatSummary { unread: number; alliance: { id: number; name: string } | null; limits: { public: number; direct: number; alliance: number; cooldown: number } }
export interface Contact { id: number; name: string; buddy: boolean; ally: boolean; online: boolean | null; unread: number; recent: boolean; preview: string; time: number | null }
export interface ChatMessage { id: number; senderId: number | null; sender: string; system: boolean; own: boolean; text: string; time: number | null; unread: boolean; reply: { id: number; sender: string; text: string } | null; replyUnavailable: boolean }
export interface ChatHistory { context: { channel: Channel; target: number; name: string; online: boolean | null; canSend: boolean }; items: ChatMessage[]; more: boolean; serverTime: number; nextSendAt: number }
export const chatRead = async <T,>(path: string, signal?: AbortSignal) => (await request<{ data: T }>('/nc/api/chat/' + path, { signal })).data
export function useChatSummary(active = false) {
  return useQuery({ queryKey: [...chatKey, 'summary'], queryFn: ({ signal }) => chatRead<ChatSummary>('summary', signal),
    refetchInterval: () => document.hidden ? false : active ? 5000 : 30000, refetchIntervalInBackground: false, retry: false })
}
export const mergeMessages = (old: ChatMessage[], incoming: ChatMessage[]) => [...new Map([...old, ...incoming].map(item => [item.id, item])).values()].sort((a, b) => a.id - b.id)
