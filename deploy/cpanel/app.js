// cPanel "Setup Node.js App" (Phusion Passenger) loads the startup file with require(), so it must be
// CommonJS. The Nuxt server is an ES module: load it with import(). Startup file in cPanel: app.js
// Passenger takes over the port by itself; NITRO_PORT/PORT are only used when run by hand (node app.js).
process.env.NODE_ENV = process.env.NODE_ENV || 'production'
import('./.output/server/index.mjs').catch((err) => {
  console.error('TicketKatun website failed to start:', err)
  process.exit(1)
})
