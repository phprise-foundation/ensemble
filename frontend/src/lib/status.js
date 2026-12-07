import { boardStore } from '../store/board.js'

const ANY_STATUS_ID = '*'
const ANY_STATUS = { id: ANY_STATUS_ID, name: 'Any status' }

export function statusOf(id) {
  if (id === ANY_STATUS_ID) return ANY_STATUS
  return boardStore.status(id) ?? { id, name: id }
}
