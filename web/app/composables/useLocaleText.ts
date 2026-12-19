/** Pick the bn/en variant of a field: tx(event, 'title') → event.title_bn or title_en. */
export function useLocaleText() {
  const { locale } = useI18n()
  function tx(obj: Record<string, any> | null | undefined, field: string): string {
    if (!obj) return ''
    const primary = obj[`${field}_${locale.value}`]
    return (primary ?? obj[`${field}_${locale.value === 'bn' ? 'en' : 'bn'}`] ?? '') as string
  }
  return { tx, locale }
}
