export class RequestError extends Error {
  constructor(message: string, public status: number) { super(message) }
}

export async function request<T>(url: string, data?: object, token?: string, signal?: AbortSignal, onStream?: (response:Response)=>Promise<T>): Promise<T> {
  const headers: Record<string,string> = { 'Accept': onStream ? 'application/x-ndjson' : 'application/json', 'X-Miao-Request': '1' }
  if (token) headers['X-CSRF-Token'] = token
  let body: BodyInit | undefined
  if (data instanceof FormData) body = data
  else if (data !== undefined) {
    body = JSON.stringify(data)
    headers['Content-Type'] = 'application/json'
  }
  let response: Response
  try {
    response = await fetch(url, { method: body === undefined ? 'GET' : 'POST', credentials: 'same-origin', referrerPolicy: 'strict-origin', headers, body, signal })
  } catch (e) {
    if (signal?.aborted) throw e
    throw new RequestError('无法连接服务器，请检查网络后重试。', 0)
  }
  if (onStream && response.ok && response.headers.get('Content-Type')?.startsWith('application/x-ndjson')) {
    return onStream(response)
  }
  const result = await response.json().catch(() => null)
  if (!response.ok || !result) {
    throw new RequestError(result?.error || (response.status === 413 ? '文件太大。' : '请求失败，请稍后重试。'), response.status)
  }
  return result
}

export const errorMessage = (e: unknown) => e instanceof Error ? e.message : '请求未完成，请稍后重试。'
