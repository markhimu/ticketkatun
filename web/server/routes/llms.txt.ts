export default defineCachedEventHandler(async (event) => {
  setHeader(event, 'Content-Type', 'text/plain; charset=utf-8')
  return await llmsText(false)
}, { maxAge: 3600, name: 'llms' })
