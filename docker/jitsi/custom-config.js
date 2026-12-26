// Use the browser's origin for local HTTP and for HTTPS behind the reverse proxy.
const xmppWebSocketUrl = new URL('/xmpp-websocket', window.location.origin);
xmppWebSocketUrl.protocol = window.location.protocol === 'https:' ? 'wss:' : 'ws:';
config.websocket = xmppWebSocketUrl.href;
