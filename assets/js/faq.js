// Perguntas frequentes em sanfona: abre e fecha deslizando; só uma aberta por vez.
export function initFaq() {
  const itens = [...document.querySelectorAll('.x-faq details')];
  if (!itens.length || matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  const alturaFechada = d =>
    d.querySelector('summary').offsetHeight + d.offsetHeight - d.clientHeight;

  function move(d, abrir) {
    const de = d.offsetHeight;
    d._anim?.cancel();
    if (abrir) d.open = true;
    const ate = abrir ? d.offsetHeight : alturaFechada(d);
    d.classList.toggle('fechando', !abrir);
    d.style.overflow = 'hidden';
    d._abrindo = abrir;
    d._anim = d.animate(
      { height: [`${de}px`, `${ate}px`] },
      { duration: 320, easing: 'cubic-bezier(.2,.7,.2,1)' }
    );
    d._anim.onfinish = () => {
      d.open = abrir;
      d.classList.remove('fechando');
      d.style.overflow = '';
      d._anim = null;
    };
  }

  itens.forEach(d => {
    d.querySelector('summary').addEventListener('click', e => {
      e.preventDefault();
      const abrir = d._anim ? !d._abrindo : !d.open;
      if (abrir) itens.filter(o => o !== d && o.open).forEach(o => move(o, false));
      move(d, abrir);
    });
  });
}
