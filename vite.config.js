import { defineConfig } from 'vite'
import { readFileSync } from 'node:fs'
import vue from '@vitejs/plugin-vue'
import { h } from 'vue'
import { renderToString } from 'vue/server-renderer'
import * as lucide from '@lucide/vue'
import * as brands from 'simple-icons'

// PHP templates and Vue controls share the same vector glyphs.
function sprite() {
  const standard = [
    'Globe', 'Mail', 'Rss', 'Search', 'Moon', 'Sun', 'Menu', 'ArrowUpRight', 'ArrowRight',
    'CalendarDays', 'Clock3', 'CornerDownRight', 'Tag', 'Tags', 'Folder', 'ChevronLeft',
    'ChevronRight', 'Pin', 'Heart', 'MessageCircle', 'Link2', 'Archive', 'UserRound',
    'ChevronDown', 'Megaphone', 'CircleX', 'Copy', 'MessagesSquare', 'ExternalLink', 'Music2', 'Ellipsis', 'Calendar', 'ArrowLeft',
    'PanelsTopLeft', 'LibraryBig', 'FolderSync', 'FileText', 'Radio', 'MessageSquareText',
  ]
  const social = ['bilibili', 'github', 'afdian', 'telegram', 'youtube', 'x', 'sinaweibo', 'zhihu',
    'discord', 'mastodon', 'tiktok', 'instagram']
  return {
    name: 'miaocc-symbols',
    async buildStart() {
      let source = '<svg xmlns="http://www.w3.org/2000/svg">'
      for (const name of standard) {
        const svg = await renderToString(h(lucide[name]))
        const content = svg.slice(svg.indexOf('>') + 1, -6)
        source += '<symbol id="' + name.toLowerCase() + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">' + content + '</symbol>'
      }
      for (const slug of social) {
        const icon = Object.values(brands).find(icon => icon.slug === slug)
        source += '<symbol id="' + slug + '" viewBox="0 0 24 24"><path fill="currentColor" d="' + icon.path + '"/></symbol>'
      }
      this.emitFile({type: 'asset', fileName: 'icons.svg', source: source + '</svg>'})
      // Include unmodified licenses for assets outside the JS graph too, e.g. Inter and the icon sprite.
      const {dependencies} = JSON.parse(readFileSync('package.json','utf8'))
      const notices = Object.keys(dependencies).map(name => {
        const file = name==='simple-icons' ? 'LICENSE.md' : 'LICENSE'
        return '## '+name+'\n\n'+readFileSync('node_modules/'+name+'/'+file,'utf8')
      })
      this.emitFile({type:'asset', fileName:'.vite/notices.txt', source:notices.join('\n\n')})
    }
  }
}

export default defineConfig({
  base: '/build/',
  publicDir: false,
  plugins: [vue(), sprite()],
  build: {
    manifest: true,
    outDir: 'public/build',
    // Keep existing content-hashed assets available to tabs opened before a release.
    emptyOutDir: false,
    rolldownOptions: {input: ['resources/site.ts', 'resources/studio.ts', 'resources/theme.ts']},
  },
})
