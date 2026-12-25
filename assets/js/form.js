import { waLink } from './config.js';

const formatCnpj = v =>
  v.replace(/\D/g, '').slice(0, 14)
    .replace(/^(\d{2})(\d)/, '$1.$2')
    .replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3')
    .replace(/\.(\d{3})(\d)/, '.$1/$2')
    .replace(/(\d{4})(\d)/, '$1-$2');

const formatPhone = v => {
  const d = v.replace(/\D/g, '').slice(0, 11);
  return d.length <= 10
    ? d.replace(/^(\d{2})(\d)/, '($1) $2').replace(/(\d{4})(\d)/, '$1-$2')
    : d.replace(/^(\d{2})(\d)/, '($1) $2').replace(/(\d{5})(\d)/, '$1-$2');
};

const val = (f, n) => (f.elements[n]?.value || '').replace(/[\u0000-\u001F\u007F]/g, ' ').trim();
const label = el => el.selectedOptions ? el.selectedOptions[0].text : el.value;

function quoteMessage(f) {
  const linhas = [['Empresa', 'empresa'], ['CNPJ', 'cnpj'], ['E-mail', 'email'], ['Telefone', 'telefone'],
    ['Cidade da planta', 'origem'], ['Destino', 'destino'], ['Serviço', 'carga'], ['Detalhes', 'detalhes']]
    .filter(([, n]) => f.elements[n] && val(f, n))
    .map(([t, n]) => `${t}: ${label(f.elements[n])}`);
  return `Olá! Quero uma proposta do Grupo LGvans.\n${linhas.join('\n')}`;
}

function showError(f, msg) {
  let box = f.querySelector('.form-error');
  if (!box) {
    box = document.createElement('p');
    box.className = 'form-error';
    box.setAttribute('role', 'alert');
    f.prepend(box);
  }
  box.textContent = msg;
  box.hidden = !msg;
}

// Envia o formulário de contato para enviar.php (e-mail comercial).
// O botão fica bloqueado até a resposta, para evitar envios duplicados.
async function enviaEmail(f) {
  const botao = f.querySelector('button[type="submit"]');
  if (botao) { botao.disabled = true; botao.dataset.texto = botao.textContent; botao.textContent = 'Enviando…'; }
  try {
    const resp = await fetch('enviar.php', { method: 'POST', body: new FormData(f) });
    const dados = await resp.json().catch(() => ({ ok: false, msg: 'Resposta inesperada do servidor.' }));
    if (dados.ok) {
      f.reset();
      showError(f, '');
      mostraOk(f, dados.msg);
    } else {
      showError(f, dados.msg || 'Não foi possível enviar agora.');
    }
  } catch (err) {
    showError(f, 'Sem conexão. Tente de novo ou chame pelo WhatsApp.');
  } finally {
    if (botao) { botao.disabled = false; botao.textContent = botao.dataset.texto; }
  }
}

function mostraOk(f, msg) {
  let box = f.querySelector('.form-ok');
  if (!box) {
    box = document.createElement('p');
    box.className = 'form-ok';
    box.setAttribute('role', 'status');
    f.prepend(box);
  }
  box.textContent = msg;
  box.hidden = false;
}

// Link "Pedir proposta" dos cards: /contato?servico=Van%20mista
function preSelecionaServico() {
  const servico = new URLSearchParams(location.search).get('servico');
  if (!servico) return;
  document.querySelectorAll('[data-quote-form] select').forEach(sel => {
    const alvo = [...sel.options].find(o => o.text.toLowerCase().startsWith(servico.toLowerCase()));
    if (alvo) sel.value = alvo.value;
  });
}

export function initForm() {
  preSelecionaServico();
  document.querySelectorAll('#cnpj').forEach(el => el.addEventListener('input', () => { el.value = formatCnpj(el.value); }));
  document.querySelectorAll('#telefone').forEach(el => el.addEventListener('input', () => { el.value = formatPhone(el.value); }));

  document.querySelectorAll('[data-quote-form]').forEach(f => {
    f.addEventListener('submit', e => {
      e.preventDefault();
      const invalid = [...f.elements].find(el => el.required && !el.value.trim());
      if (invalid) { showError(f, 'Preencha os campos obrigatórios.'); invalid.focus(); return; }
      const cnpj = f.elements.cnpj;
      if (cnpj && cnpj.value && cnpj.value.replace(/\D/g, '').length !== 14) {
        showError(f, 'CNPJ incompleto. Confira os 14 números.'); cnpj.focus(); return;
      }
      const email = f.elements.email;
      if (email && email.value && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email.value.trim())) {
        showError(f, 'E-mail inválido. Confira o endereço.'); email.focus(); return;
      }
      const tel = f.elements.telefone;
      if (tel && tel.value && ![10, 11].includes(tel.value.replace(/\D/g, '').length)) {
        showError(f, 'Telefone incompleto. Informe o DDD e o número.'); tel.focus(); return;
      }
      const det = f.elements.detalhes;
      if (det && det.value.length > 600) {
        showError(f, 'Detalhes muito longos. Use até 600 caracteres.'); det.focus(); return;
      }
      showError(f, '');
      if (f.hasAttribute('data-envia-email')) { enviaEmail(f); return; }
      window.open(waLink(quoteMessage(f)), '_blank', 'noopener');
    });
  });
}
