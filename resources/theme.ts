// Run before the first stylesheet so returning readers don't see a theme flash.
try {
  if (localStorage.getItem('miaocc-theme') === 'night') document.documentElement.dataset.theme = 'night'
} catch { /* storage can be unavailable */ }
