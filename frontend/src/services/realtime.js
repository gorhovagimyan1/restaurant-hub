import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import http from './http'

/**
 * WebSocket link to the backend (Laravel Reverb) for the live staff boards.
 *
 * The socket only carries a "something changed" nudge; the boards then
 * refetch through the normal API. The server says whether realtime is on and
 * which channel to join (GET /dashboard/realtime), and the socket connects
 * back to this page's own origin — Caddy (prod) or the Vite proxy (dev)
 * forwards /app to Reverb — so nothing needs baking into the build.
 */

let echo = null
let channelName = null

export async function fetchRealtimeConfig() {
  const { data } = await http.get('/dashboard/realtime')
  return data.data
}

function connect(key) {
  const secure = window.location.protocol === 'https:'
  const port = Number(window.location.port) || (secure ? 443 : 80)

  return new Echo({
    broadcaster: 'reverb',
    key,
    Pusher,
    wsHost: window.location.hostname,
    wsPort: port,
    wssPort: port,
    forceTLS: secure,
    enabledTransports: ['ws', 'wss'],
    // Private channels are authorised with the same bearer token as the API.
    authorizer: (channel) => ({
      authorize: (socketId, callback) => {
        http
          .post('/broadcasting/auth', { socket_id: socketId, channel_name: channel.name })
          .then(({ data }) => callback(null, data))
          .catch((error) => callback(error))
      },
    }),
  })
}

/**
 * Listen for board activity. `onActivity` fires for every change;
 * `onStatus(connected)` reports the socket going up or down, so the caller
 * can fall back to fast polling while it's down.
 *
 * Resolves to an unsubscribe function, or null when realtime is off.
 */
export async function subscribeToBoard({ onActivity, onStatus }) {
  const config = await fetchRealtimeConfig()
  if (!config?.enabled || !config.key) return null

  if (!echo) echo = connect(config.key)

  // A different restaurant (re-login as someone else): drop the old channel.
  if (channelName && channelName !== config.channel) echo.leave(channelName)
  channelName = config.channel

  const channel = echo.private(channelName)
  channel.listen('.activity', (payload) => onActivity?.(payload))

  const connection = echo.connector.pusher.connection
  const onStateChange = ({ current }) => onStatus?.(current === 'connected')
  connection.bind('state_change', onStateChange)
  onStatus?.(connection.state === 'connected')

  return () => {
    connection.unbind('state_change', onStateChange)
    channel.stopListening('.activity')
  }
}

/** Close the socket entirely (on logout), so the next user starts clean. */
export function disconnectRealtime() {
  if (!echo) return
  echo.disconnect()
  echo = null
  channelName = null
}
