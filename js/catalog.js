(() => {
  const grid = document.getElementById('api-catalog');
  if (!grid) return;
  const { formToken, search, category } = grid.dataset;
  function node(tag, className, text) {
    const el = document.createElement(tag);
    if (className) el.className = className;
    if (text !== undefined) el.textContent = text;
    return el;
  }
  function hidden(name, value) {
    const el = node('input'); el.type = 'hidden'; el.name = name; el.value = value; return el;
  }
  function card(p) {
    const el = node('div', 'product-card');
    const wrap = node('div', 'product-image-wrap');
    const img = node('img'); img.src = 'products/' + encodeURIComponent(p.image); img.alt = p.name; wrap.append(img);
    const actions = node('div', 'product-actions');
    const detail = node('a', 'btn', 'VIEW DETAILS'); detail.href = 'user_product.php?productID=' + encodeURIComponent(p.id); detail.style.width = '100%';
    const form = node('form'); form.method = 'POST'; form.action = 'user_cart.php'; form.style.margin = '0';
    const add = node('button', 'btn', 'ADD TO CART'); add.type = 'submit'; add.name = 'add_to_cart'; add.style.width = '100%';
    form.append(hidden('form_token', formToken), hidden('productID', p.id), hidden('quantity', '1'), add);
    actions.append(detail, form);
    el.append(wrap, node('p', 'product-category', p.category), node('h3', '', p.name), node('p', 'price', '₱' + Number(p.price).toLocaleString('en-PH', {minimumFractionDigits:2,maximumFractionDigits:2})), actions);
    return el;
  }
  function message(text) {
    const p = node('p', '', text); p.style.gridColumn = '1/-1'; p.style.textAlign = 'center'; p.setAttribute('role','status'); grid.replaceChildren(p); return p;
  }
  async function load() {
    message('Loading products…');
    try {
      let offset = 0; const fragment = document.createDocumentFragment();
      while (true) {
        const query = new URLSearchParams({ limit: '100', offset: String(offset), search, category });
        const { data } = await TalaTradeAPI.request('products?' + query, formToken);
        for (const p of data) fragment.append(card(p));
        if (data.length < 100) break;
        offset += 100;
      }
      if (fragment.childNodes.length) grid.replaceChildren(fragment); else message('No products found.');
    } catch (error) {
      const p = message(error.message + ' ');
      const retry = node('button', 'btn', 'Retry'); retry.type = 'button'; retry.addEventListener('click', load); p.append(retry);
    }
  }
  load();
})();
