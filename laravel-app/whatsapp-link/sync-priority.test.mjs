import assert from 'node:assert/strict'
import fs from 'fs'
import { eventLane, takeLane, userIsChatting } from './sync-priority.mjs'

assert.equal(eventLane({ kind: 'message', live: true }), 'live')
assert.equal(eventLane({ kind: 'receipt' }), 'live')
assert.equal(eventLane({ kind: 'presence' }), 'live')
assert.equal(eventLane({ kind: 'message', live: false }), 'back')
assert.equal(eventLane({ kind: 'contact' }), 'back')
assert.equal(eventLane({ kind: 'history' }), 'back')
assert.equal(eventLane({ kind: 'media' }), 'back')

assert.equal(userIsChatting(1_000, 500), true)
assert.equal(userIsChatting(1_000, 1_000), false)
assert.equal(userIsChatting(0, 10), false)

const rows = [
  { seq: 1, generation: 2, kind: 'contact' },
  { seq: 2, generation: 1, kind: 'contact' },
  { seq: 3, generation: 2, kind: 'contact' },
  { seq: 4, generation: 2, kind: 'contact' },
]
assert.deepEqual(takeLane(rows, 1, 2, 2).map((row) => row.seq), [3, 4])
assert.deepEqual(takeLane(rows, 4, 2, 8), [])

const source = fs.readFileSync(new URL('./server.mjs', import.meta.url), 'utf8')
assert.ok(source.includes('function scheduleQuietSync(entry, refresh)'))
assert.ok(source.includes('function queueStoredContacts(entry)'))
assert.ok(source.includes('if (kind && live)'))
assert.ok(source.includes("url.searchParams.get('busy') === '1'"))
assert.ok(source.includes('const background = userIsChatting(entry) ? [] : takeLane'))
const syncAt = source.indexOf("parts[2] === 'sync'")
const syncBlock = source.slice(syncAt, syncAt + 900)
assert.ok(syncBlock.includes('scheduleQuietSync'))
assert.equal(syncBlock.includes('pullAddressBook'), false)
const openAt = source.indexOf("update.connection === 'open'")
const openBlock = source.slice(openAt, source.indexOf("update.connection === 'close'"))
assert.ok(openBlock.includes('scheduleQuietSync(entry, false)'))
assert.ok(openBlock.includes('queueStoredContacts(entry)'))
assert.equal(openBlock.includes('scheduleInboxSync'), false)
