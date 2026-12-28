import QRCode from 'qrcode'

// The URL a customer lands on after scanning, resolved by /t/:token.
export function tableUrl(table) {
  return table.qr_token ? `${window.location.origin}/t/${table.qr_token}` : ''
}

const esc = (v) => String(v).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c])

// One table: a big code alone on the page. Several: six cards per A4 page with
// dashed lines to cut along.
const STYLES = `
  * { box-sizing: border-box; }
  body { margin: 0; font-family: system-ui, sans-serif; text-align: center; color: #1c1917; }
  h1 { margin: 0; font-size: 22px; overflow-wrap: anywhere; }
  p { margin: 4px 0 10px; font-size: 12px; color: #555; }
  svg { display: block; width: 52mm; height: 52mm; margin: 0 auto; }
  .page { display: grid; grid-template-columns: 1fr 1fr; grid-template-rows: repeat(3, 1fr); height: 270mm; break-after: page; }
  .page:last-child { break-after: auto; }
  .card { display: flex; flex-direction: column; justify-content: center; border: 1px dashed #bbb; padding: 4mm; overflow: hidden; }
  .single { padding: 40px; }
  .single h1 { font-size: 28px; }
  .single p { font-size: 16px; margin-bottom: 24px; }
  .single svg { width: 85mm; height: 85mm; }
  @page { size: A4; margin: 10mm; }
`

/**
 * Open a print view with the QR codes of the given tables.
 * Returns false when the browser blocked the window.
 */
export async function printTableQrs(tables, { title, caption }) {
  const printable = tables.filter((table) => table.qr_token)
  if (!printable.length) return true

  // Opened before any waiting: browsers only allow it straight from the click.
  const win = window.open('', '_blank')
  if (!win) return false

  const cards = await Promise.all(
    printable.map(async (table) => {
      const svg = await QRCode.toString(tableUrl(table), { type: 'svg', margin: 1, color: { dark: '#1c1917', light: '#ffffff' } })
      return `<h1>${esc(table.name)}</h1><p>${esc(caption)}</p>${svg}`
    }),
  )

  let body
  if (cards.length === 1) {
    body = `<div class="single">${cards[0]}</div>`
  } else {
    const pages = []
    for (let i = 0; i < cards.length; i += 6) {
      pages.push(`<section class="page">${cards.slice(i, i + 6).map((c) => `<div class="card">${c}</div>`).join('')}</section>`)
    }
    body = pages.join('')
  }

  win.document.write(
    `<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>${esc(title)}</title><style>${STYLES}</style></head><body>${body}</body></html>`,
  )
  win.document.close()
  win.focus()
  // Let the page lay out first, or some browsers print it blank.
  setTimeout(() => win.print(), 250)
  return true
}
