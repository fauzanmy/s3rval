// Loaded in <head> without defer, so that the theme is set before the page is displayed.
// A separate file, not inline, so that the Content-Security-Policy stays strict.
const saved = localStorage.getItem('theme');
const dark = saved ? saved === 'dark' : matchMedia('(prefers-color-scheme: dark)').matches;

document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
