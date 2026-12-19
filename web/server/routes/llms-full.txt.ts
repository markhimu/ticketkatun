export default defineCachedEventHandler(async (event) => {
  setHeader(event, 'Content-Type', 'text/plain; charset=utf-8')
  return await llmsText(true)
}, { maxAge: 600, name: 'llms-full' })
