// Petits confort de l'espace admin (aucune donnée envoyée ailleurs).
(() => {
  'use strict';
  const menu = document.querySelector('.a-menu');
  const nav = document.querySelector('#a-nav');
  if (menu && nav) menu.addEventListener('click', () => {
    const open = nav.classList.toggle('is-open');
    menu.setAttribute('aria-expanded', String(open));
  });

  // Confirmation avant une action irréversible.
  document.addEventListener('click', event => {
    const button = event.target.closest('[data-confirm]');
    if (button && !window.confirm(button.dataset.confirm)) event.preventDefault();
  });

  // Copier un lien de paiement.
  document.querySelectorAll('[data-copy]').forEach(button => button.addEventListener('click', async () => {
    const input = button.parentElement.querySelector('input');
    try { await navigator.clipboard.writeText(input.value); }
    catch { input.select(); document.execCommand('copy'); }
    const label = button.textContent;
    button.textContent = 'Copié ✓';
    setTimeout(() => { button.textContent = label; }, 1800);
  }));

  // Statut d'une demande : enregistrement dès le choix.
  document.querySelectorAll('[data-autosubmit]').forEach(select => select.addEventListener('change', () => select.form.requestSubmit()));

  // Acompte (ou solde) de 50 % calculé depuis le montant du devis.
  document.querySelectorAll('[data-deposit]').forEach(button => button.addEventListener('click', () => {
    const form = button.closest('form');
    const quote = parseFloat((form.querySelector('[data-quote]').value || '').replace(/[\s  €]/g, '').replace(',', '.'));
    if (!Number.isFinite(quote) || quote <= 0) { form.querySelector('[data-quote]').focus(); return; }
    const deposit = Math.round(quote * 50) / 100;
    form.querySelector('[data-amount]').value = deposit.toFixed(2).replace('.', ',').replace(',00', '');
    const label = form.querySelector('[name="label"]');
    if (label && label.value && !/devis de/i.test(label.value)) label.value = `${label.value} (devis de ${quote.toLocaleString('fr-FR')} €)`;
  }));

  // Identifiant de modèle rempli à partir du nom.
  const source = document.querySelector('[data-slug-source]');
  const target = document.querySelector('[data-slug-target]');
  if (source && target) {
    let manual = target.value !== '';
    target.addEventListener('input', () => { manual = target.value !== ''; });
    source.addEventListener('input', () => {
      if (manual) return;
      target.value = source.value.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 80);
    });
  }
})();
