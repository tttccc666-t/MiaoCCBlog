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
export const bookKey=(list:Shelf)=>prefix+list
export function isReference(value:unknown):value is Pick<Book,'id'|'slug'|'title'|'time'> {
  if (!value || typeof value!=='object') return false
  const {id,slug,title,time}=value as Book
  return Number.isSafeInteger(id)&&id>0&&typeof title==='string'&&title.length>0&&title.length<=300
    &&typeof slug==='string'&&slug.length<=200&&/^[\p{L}\p{N}][\p{L}\p{N}_-]*$/u.test(slug)
    &&Number.isSafeInteger(time)&&time>0&&time<8640000000000000
}
export function isBook(value:unknown):value is Book {
  if (!isReference(value)) return false
  const {category,progress}=value as Book
  return typeof category==='string'&&category.length<=64&&Number.isFinite(progress)&&progress>=0&&progress<=100
}
export function books(list: Shelf): Book[] {
  try {
    const rows: unknown = JSON.parse(localStorage.getItem(bookKey(list)) || '[]')
    if (!Array.isArray(rows)) return []
    return rows.filter(isBook)
  } catch { return [] }
}
export function writeBooks(list: Shelf, rows: Book[]) {
  localStorage.setItem(bookKey(list), JSON.stringify(list === 'recent' ? rows.slice(0, 60) : rows))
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
