/**
 * Live chats stay ahead of the address book and file sync.
 * A contact or an old message must not take a sequence the inbox is waiting on.
 */

const BACKGROUND = {
  contact: true,
  chat: true,
  history: true,
  'history-page': true,
  media: true,
}

export function eventLane(event) {
  if (!event || typeof event !== 'object') return 'live'
  if (event.live === true) return 'live'
  if (event.kind === 'message') return 'back'
  if (BACKGROUND[event.kind]) return 'back'
  return 'live'
}

export function userIsChatting(chatUntil, now) {
  return Number(chatUntil) > Number(now || 0)
}

export function takeLane(rows, after, generation, limit) {
  const out = []
  const cap = limit > 0 ? limit : 0
  const list = Array.isArray(rows) ? rows : []
  for (let i = 0; i < list.length; i++) {
    const row = list[i]
    if (!row || Number(row.generation) !== Number(generation)) continue
    if (!(Number(row.seq) > Number(after))) continue
    out.push(row)
    if (out.length >= cap) break
  }
  return out
}
