// Executed before styles: keep the two themes independent and prevent a first-frame flash.
try {
  const root=document.documentElement
  const theme=root.hasAttribute('data-studio') ? 'miaocc-studio-theme' : 'miaocc-theme'
  if (localStorage.getItem(theme)==='night') root.dataset.theme='night'
  if (JSON.parse(localStorage.getItem('miaocc-feedback') || '{}')?.quiet) root.dataset.motion='reduced'
} catch { /* Storage may be disabled. */ }
