/* The sales page's stock example, and a cart that counts again when something changes. Both pages work without it. */
document.querySelectorAll('[data-stock]').forEach((box) => {
  const full = Number(box.dataset.stock);
  const counts = box.querySelectorAll('[data-stock-count]');
  const sells = box.querySelectorAll('[data-stock-sell]');
  const say = box.querySelector('[data-stock-say]');
  const again = box.querySelector('[data-stock-again]');
  let left = full;
  const show = (text) => {
    counts.forEach((c) => { c.textContent = String(left); c.classList.toggle('is-out', left === 0); });
    sells.forEach((b) => { b.disabled = left === 0; });
    say.textContent = text;
    again.hidden = left === full;
  };
  sells.forEach((b) => b.addEventListener('click', () => {
    left -= 1;
    show(left === 0 ? 'Sold out everywhere, so nobody can buy a fifth' : `Sold on ${b.dataset.stockSell === 'Your store' ? 'your store' : b.dataset.stockSell}, ${left} left everywhere`);
    if (left === 0) again.focus();
  }));
  again.addEventListener('click', () => { left = full; show(`${full} in stock`); sells[0].focus(); });
});

const cart = document.querySelector('[data-cart]');
if (cart) {
  cart.querySelector('[data-cart-update]').hidden = true;
  let wait = null;
  cart.addEventListener('change', () => {
    window.clearTimeout(wait);
    wait = window.setTimeout(() => { if (cart.reportValidity()) cart.submit(); }, 350);
  });
}
