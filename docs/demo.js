const avviso = document.querySelector('.demo-avviso');
let timer;
document.addEventListener('click', (e) => {
  const spento = e.target.closest('.demo-off');
  if (!spento) return;
  e.preventDefault();
  avviso.hidden = false;
  clearTimeout(timer);
  timer = setTimeout(() => { avviso.hidden = true; }, 2200);
});
const apri = document.getElementById('apri-menu');
apri?.addEventListener('click', () => {
  const aperto = document.getElementById('navbar-menu').classList.toggle('show');
  apri.setAttribute('aria-expanded', aperto);
});
