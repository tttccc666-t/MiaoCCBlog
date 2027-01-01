export interface Book {
  id: number
  slug: string
  title: string
  category: string
  time: number
  progress: number
}
export type Shelf = 'saved' | 'recent'
const prefix = 'miaocc-books-'
export function books(list: Shelf): Book[] {
  try {
    const rows: unknown = JSON.parse(localStorage.getItem(prefix + list) || '[]')
    if (!Array.isArray(rows)) return []
    return rows.filter(item => item && Number.isInteger(item.id) && typeof item.title === 'string'
      && typeof item.category === 'string' && typeof item.slug === 'string' && /^[\p{L}\p{N}][\p{L}\p{N}_-]*$/u.test(item.slug)
      && Number.isFinite(item.progress) && item.progress >= 0 && item.progress <= 100 && Number.isFinite(item.time))
  } catch { return [] }
}
export function writeBooks(list: Shelf, rows: Book[]) {
  localStorage.setItem(prefix + list, JSON.stringify(list === 'recent' ? rows.slice(0, 60) : rows))
}
export function tracking() {
  try { return localStorage.getItem(prefix + 'pause') !== '1' } catch { return false }
}
export function setTracking(enabled: boolean) {
  localStorage.setItem(prefix + 'pause', enabled ? '0' : '1')
}
export const updateBook = (list: Shelf, book: Book) =>
  writeBooks(list, [book, ...books(list).filter(row => row.id !== book.id)])
export const removeBook = (list: Shelf, id: number) =>
  writeBooks(list, books(list).filter(row => row.id !== id))
