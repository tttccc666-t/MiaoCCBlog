import hljs from 'highlight.js/lib/common'
import 'highlight.js/styles/github-dark.css'
export function highlight() {
  document.querySelectorAll<HTMLElement>('.prose pre code[class*=language-]').forEach((block) => {
    const language = block.className.match(/language-([\w+#-]+)/)?.[1]
    if (!block.dataset.highlighted && language && hljs.getLanguage(language)) hljs.highlightElement(block)
  })
}
