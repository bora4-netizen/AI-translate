import { useCallback, useEffect, useRef, useState } from 'react'
import type { FormEvent, KeyboardEvent } from 'react'
import { Bot, MessageSquarePlus, Pencil, Send, Trash2, User as UserIcon } from 'lucide-react'
import { api, errorMessage } from '../api'
import { Alert, EmptyState, LoadingBlock, PageHeader, QuotaBar, Spinner } from '../components/ui'
import { useConfig } from '../context/ConfigContext'
import { formatDate } from '../utils'
import type { AiConversation, AiMessage, QuotaInfo } from '../types'

interface SendMessageResponse {
  conversation: AiConversation
  user_message: AiMessage
  assistant_message: AiMessage
  quota: QuotaInfo | null
}

export default function AssistantPage() {
  const { config } = useConfig()

  const [conversations, setConversations] = useState<AiConversation[]>([])
  const [listLoading, setListLoading] = useState(true)
  const [listError, setListError] = useState<string | null>(null)
  const [reloadKey, setReloadKey] = useState(0)

  const [activeId, setActiveId] = useState<number | null>(null)
  const [activeConversation, setActiveConversation] = useState<AiConversation | null>(null)
  const [detailLoading, setDetailLoading] = useState(false)
  const [detailError, setDetailError] = useState<string | null>(null)

  const [creating, setCreating] = useState(false)
  const [deletingId, setDeletingId] = useState<number | null>(null)
  const [message, setMessage] = useState('')
  const [sending, setSending] = useState(false)
  const [sendError, setSendError] = useState<string | null>(null)
  const [quota, setQuota] = useState<QuotaInfo | null>(null)
  const messagesEndRef = useRef<HTMLDivElement | null>(null)

  useEffect(() => {
    let cancelled = false
    setListLoading(true)
    setListError(null)
    api<AiConversation[]>('/assistant/conversations', { query: { per_page: 50 } })
      .then(({ data }) => {
        if (cancelled) return
        setConversations(data)
        setActiveId((current) => {
          if (current !== null && data.some((item) => item.id === current)) return current
          return data[0]?.id ?? null
        })
      })
      .catch((err) => {
        if (!cancelled) setListError(errorMessage(err, 'Unable to load conversations.'))
      })
      .finally(() => {
        if (!cancelled) setListLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [reloadKey])

  useEffect(() => {
    if (activeId === null) {
      setActiveConversation(null)
      setDetailError(null)
      return
    }
    let cancelled = false
    setDetailLoading(true)
    setDetailError(null)
    setSendError(null)
    api<AiConversation>(`/assistant/conversations/${activeId}`)
      .then(({ data }) => {
        if (!cancelled) setActiveConversation(data)
      })
      .catch((err) => {
        if (!cancelled) setDetailError(errorMessage(err, 'Unable to load conversation.'))
      })
      .finally(() => {
        if (!cancelled) setDetailLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [activeId])

  const messageCount = activeConversation?.messages?.length ?? 0
  useEffect(() => {
    messagesEndRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' })
  }, [messageCount, sending, activeId])

  const createConversation = async () => {
    setCreating(true)
    setListError(null)
    try {
      const { data } = await api<AiConversation>('/assistant/conversations', {
        method: 'POST',
        body: { title: 'New conversation' },
      })
      setConversations((current) => [data, ...current.filter((item) => item.id !== data.id)])
      setActiveId(data.id)
      setActiveConversation({ ...data, messages: data.messages ?? [] })
      setSendError(null)
    } catch (err) {
      setListError(errorMessage(err, 'Unable to create a conversation.'))
    } finally {
      setCreating(false)
    }
  }

  const deleteConversation = async (conversation: AiConversation) => {
    if (!window.confirm(`Delete "${conversation.title}" and all its messages?`)) return
    setDeletingId(conversation.id)
    setListError(null)
    try {
      await api(`/assistant/conversations/${conversation.id}`, { method: 'DELETE' })
      const remaining = conversations.filter((item) => item.id !== conversation.id)
      setConversations(remaining)
      if (activeId === conversation.id) {
        setActiveId(remaining[0]?.id ?? null)
        setActiveConversation(null)
      }
    } catch (err) {
      setListError(errorMessage(err, 'Unable to delete conversation.'))
    } finally {
      setDeletingId(null)
    }
  }

  const renameConversation = async (conversation: AiConversation) => {
    const nextTitle = window.prompt('Rename conversation', conversation.title)
    if (!nextTitle || !nextTitle.trim()) return
    try {
      const { data } = await api<AiConversation>(`/assistant/conversations/${conversation.id}`, {
        method: 'PATCH',
        body: { title: nextTitle.trim() },
      })
      setConversations((current) =>
        current.map((item) =>
          item.id === data.id ? { ...item, title: data.title } : item,
        ),
      )
      if (activeConversation?.id === data.id) {
        setActiveConversation((prev) => (prev ? { ...prev, title: data.title } : prev))
      }
    } catch (err) {
      setListError(errorMessage(err, 'Unable to rename conversation.'))
    }
  }

  const handleSend = useCallback(
    async (event?: FormEvent) => {
      event?.preventDefault()
      const text = message.trim()
      if (!text || !activeId || sending) return
      setSending(true)
      setSendError(null)
      try {
        const { data } = await api<SendMessageResponse>(
          `/assistant/conversations/${activeId}/messages`,
          { method: 'POST', body: { message: text } },
        )
        setQuota(data.quota)
        setActiveConversation((prev) => {
          if (!prev || prev.id !== data.conversation.id) {
            return {
              ...data.conversation,
              messages: [data.user_message, data.assistant_message],
            }
          }
          return {
            ...prev,
            ...data.conversation,
            messages: [...(prev.messages ?? []), data.user_message, data.assistant_message],
          }
        })
        setConversations((current) =>
          current.map((item) =>
            item.id === data.conversation.id
              ? {
                  ...item,
                  title: data.conversation.title,
                  last_message_at: data.conversation.last_message_at,
                  model: data.conversation.model,
                }
              : item,
          ),
        )
        setMessage('')
      } catch (err) {
        setSendError(errorMessage(err, 'The assistant could not reply. Please try again.'))
      } finally {
        setSending(false)
      }
    },
    [activeId, message, sending],
  )

  const handleKeyDown = (event: KeyboardEvent<HTMLTextAreaElement>) => {
    if (event.key === 'Enter' && !event.shiftKey) {
      event.preventDefault()
      void handleSend()
    }
  }

  const featureEnabled = config?.features.ai_assistant !== false
  const providerReady = config?.capabilities.assistant !== false
  const quotaInfo = quota ?? config?.usage.assistant ?? null
  const maxChars = config?.limits.assistant_message_max_chars ?? 6000

  return (
    <div className="container page">
      {!featureEnabled && (
        <Alert kind="warning">The AI assistant is disabled by the administrator.</Alert>
      )}
      {!providerReady && (
        <Alert kind="warning">
          The AI assistant requires OpenAI. Add an OpenAI API key in Admin → Providers to enable it.
        </Alert>
      )}

      <PageHeader
        title="AI assistant"
        subtitle="Ask about a translation, explore alternatives or get writing and grammar help."
        actions={
          quotaInfo && (
            <div className="header-quota">
              <QuotaBar used={quotaInfo.used} limit={quotaInfo.limit} label="Daily assistant quota" />
            </div>
          )
        }
      />

      {listError && (
        <Alert kind="error" onRetry={() => setReloadKey((value) => value + 1)}>
          {listError}
        </Alert>
      )}

      <div className="assistant-layout">
        <aside className="card assistant-sidebar">
          <div className="assistant-sidebar-head">
            <h2>Conversations</h2>
            <button
              type="button"
              className="btn btn-primary btn-sm"
              onClick={() => void createConversation()}
              disabled={creating || !featureEnabled}
            >
              {creating ? <Spinner size={14} /> : <MessageSquarePlus size={15} />}
              New
            </button>
          </div>
          {listLoading && conversations.length === 0 ? (
            <LoadingBlock label="Loading…" />
          ) : conversations.length === 0 ? (
            <p className="muted small">No conversations yet. Start a new chat.</p>
          ) : (
            <div className="conversation-list">
              {conversations.map((conversation) => (
                <div
                  key={conversation.id}
                  className={`conversation-item ${activeId === conversation.id ? 'active' : ''}`}
                >
                  <button
                    type="button"
                    className="conversation-select"
                    onClick={() => setActiveId(conversation.id)}
                  >
                    <strong>{conversation.title}</strong>
                    <span className="muted small">{formatDate(conversation.created_at)}</span>
                  </button>
                  <div className="conversation-actions">
                    <button
                      type="button"
                      className="icon-btn"
                      onClick={() => void renameConversation(conversation)}
                      title="Rename conversation"
                    >
                      <Pencil size={14} />
                    </button>
                    <button
                      type="button"
                      className="icon-btn icon-btn-danger"
                      onClick={() => void deleteConversation(conversation)}
                      disabled={deletingId === conversation.id}
                      title="Delete conversation"
                    >
                      <Trash2 size={14} />
                    </button>
                  </div>
                </div>
              ))}
            </div>
          )}
        </aside>

        <section className="card assistant-chat">
          {activeId === null ? (
            <EmptyState
              title="Start a conversation"
              description="Create a new conversation to ask the assistant anything about translation, grammar or writing."
              action={
                <button
                  type="button"
                  className="btn btn-primary"
                  onClick={() => void createConversation()}
                  disabled={creating || !featureEnabled}
                >
                  <MessageSquarePlus size={16} /> New conversation
                </button>
              }
            />
          ) : detailLoading && !activeConversation ? (
            <LoadingBlock label="Loading conversation…" />
          ) : detailError ? (
            <Alert kind="error" onRetry={() => setActiveId(activeId)}>
              {detailError}
            </Alert>
          ) : (
            <>
              <div className="chat-head">
                <div>
                  <h2>{activeConversation?.title ?? 'Conversation'}</h2>
                  {activeConversation?.context_translation && (
                    <p className="muted small">
                      Context: {activeConversation.context_translation.source_text.slice(0, 80)}
                    </p>
                  )}
                </div>
                {activeConversation?.model && (
                  <span className="badge badge-neutral">{activeConversation.model}</span>
                )}
              </div>

              <div className="chat-messages">
                {(activeConversation?.messages ?? []).length === 0 ? (
                  <div className="chat-empty">
                    <Bot size={26} />
                    <p>
                      Ask anything, for example: “Explain the grammar of this sentence”, “Make this
                      more formal” or “Suggest alternatives for this phrase”.
                    </p>
                  </div>
                ) : (
                  (activeConversation?.messages ?? [])
                    .filter((item) => item.role !== 'system')
                    .map((item) => (
                      <div key={item.id} className={`chat-bubble-row ${item.role === 'user' ? 'user' : 'assistant'}`}>
                        <div className="chat-avatar">
                          {item.role === 'user' ? <UserIcon size={16} /> : <Bot size={16} />}
                        </div>
                        <div className={`chat-bubble chat-${item.role}`}>
                          <p className="pre-line">{item.content}</p>
                          <span className="chat-time">{formatDate(item.created_at)}</span>
                        </div>
                      </div>
                    ))
                )}
                {sending && (
                  <div className="chat-bubble-row assistant">
                    <div className="chat-avatar">
                      <Bot size={16} />
                    </div>
                    <div className="chat-bubble chat-assistant">
                      <span className="typing">
                        <Spinner size={15} /> Thinking…
                      </span>
                    </div>
                  </div>
                )}
                <div ref={messagesEndRef} />
              </div>

              {sendError && <Alert kind="error">{sendError}</Alert>}

              <form className="chat-input-row" onSubmit={(event) => void handleSend(event)}>
                <textarea
                  className="textarea chat-input"
                  value={message}
                  onChange={(event) => setMessage(event.target.value.slice(0, maxChars))}
                  onKeyDown={handleKeyDown}
                  placeholder="Write a message… (Enter to send, Shift+Enter for a new line)"
                  rows={2}
                  disabled={sending || !featureEnabled}
                />
                <div className="chat-input-meta">
                  <span className="muted small">
                    {message.length}/{maxChars}
                  </span>
                  <button
                    type="submit"
                    className="btn btn-primary"
                    disabled={sending || !message.trim() || !featureEnabled}
                  >
                    {sending ? <Spinner size={16} /> : <Send size={16} />}
                    Send
                  </button>
                </div>
              </form>
            </>
          )}
        </section>
      </div>
    </div>
  )
}
