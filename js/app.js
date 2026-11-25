(() => {
  const STORAGE_KEY = "emart4u-cart-v1";
  const API_PRODUCTS = "/api/products.php";

  let products = normalizeProducts(
    Array.isArray(window.EMART_PRODUCTS) ? window.EMART_PRODUCTS : []
  );

  const els = {
    grid: document.getElementById("product-grid"),
    empty: document.getElementById("empty-state"),
    clearFilters: document.getElementById("clear-filters"),
    filters: document.getElementById("category-filters"),
    search: document.getElementById("product-search"),
    searchForm: document.querySelector(".search-form"),
    resultsMeta: document.getElementById("results-meta"),
    cartOpen: document.getElementById("cart-open"),
    cartClose: document.getElementById("cart-close"),
    cartDrawer: document.getElementById("cart-drawer"),
    cartBackdrop: document.getElementById("cart-backdrop"),
    cartItems: document.getElementById("cart-items"),
    cartEmpty: document.getElementById("cart-empty"),
    cartCount: document.getElementById("cart-count"),
    cartSubtotal: document.getElementById("cart-subtotal"),
    toast: document.getElementById("toast"),
  };

  let activeCategory = "all";
  let searchQuery = "";
  let cart = loadCart();
  let lastFocus = null;
  let toastTimer = null;

  function normalizeProducts(list) {
    return list.map((p) => ({
      ...p,
      price: Number(p.price) || 0,
      stock: Number.isFinite(Number(p.stock)) ? Math.max(0, Number(p.stock)) : 99,
    }));
  }

  function inStock(product) {
    return Number(product.stock) > 0;
  }

  function formatPrice(npr) {
    const amount = Number(npr) || 0;
    return `Rs. ${amount.toLocaleString("en-NP")}`;
  }

  function loadCart() {
    try {
      const raw = localStorage.getItem(STORAGE_KEY);
      if (!raw) return {};
      const parsed = JSON.parse(raw);
      if (!parsed || typeof parsed !== "object") return {};
      const next = {};
      for (const [id, qty] of Object.entries(parsed)) {
        const n = Number(qty);
        if (Number.isFinite(n) && n > 0) next[id] = Math.floor(n);
      }
      return next;
    } catch {
      return {};
    }
  }

  function saveCart() {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(cart));
  }

  function pruneCartToStock() {
    let changed = false;
    for (const id of Object.keys(cart)) {
      const product = products.find((p) => p.id === id);
      if (!product || !inStock(product)) {
        delete cart[id];
        changed = true;
        continue;
      }
      if (cart[id] > product.stock) {
        cart[id] = product.stock;
        changed = true;
      }
    }
    if (changed) saveCart();
  }

  function cartEntries() {
    return Object.entries(cart)
      .map(([id, qty]) => {
        const product = products.find((p) => p.id === id);
        return product ? { product, qty } : null;
      })
      .filter(Boolean);
  }

  function cartItemCount() {
    return cartEntries().reduce((sum, item) => sum + item.qty, 0);
  }

  function cartSubtotal() {
    return cartEntries().reduce(
      (sum, item) => sum + item.product.price * item.qty,
      0
    );
  }

  function filteredProducts() {
    const q = searchQuery.trim().toLowerCase();
    return products.filter((p) => {
      const categoryOk =
        activeCategory === "all" || p.category === activeCategory;
      if (!categoryOk) return false;
      if (!q) return true;
      const haystack = `${p.name} ${p.category} ${p.description || ""}`.toLowerCase();
      return haystack.includes(q);
    });
  }

  function renderProducts() {
    const list = filteredProducts();
    els.grid.innerHTML = "";

    if (list.length === 0) {
      els.empty.hidden = false;
      els.resultsMeta.textContent = "0 products found";
      return;
    }

    els.empty.hidden = true;
    const filterLabel =
      activeCategory === "all" ? "all categories" : activeCategory;
    const searchBit = searchQuery.trim()
      ? ` matching “${searchQuery.trim()}”`
      : "";
    els.resultsMeta.textContent = `${list.length} product${
      list.length === 1 ? "" : "s"
    } in ${filterLabel}${searchBit}`;

    const frag = document.createDocumentFragment();
    list.forEach((product) => {
      const available = inStock(product);
      const card = document.createElement("article");
      card.className = "product-card" + (available ? "" : " is-out-of-stock");
      card.dataset.productId = product.id;
      card.innerHTML = `
        <div class="product-media">
          <img src="${escapeAttr(product.image)}" alt="${escapeAttr(
            product.name
          )}" loading="lazy" width="800" height="800" />
        </div>
        <div class="product-body">
          <p class="product-category">${escapeHtml(product.category)}</p>
          <h3 class="product-name">${escapeHtml(product.name)}</h3>
          <p class="product-price">${formatPrice(product.price)}</p>
          ${
            available
              ? `<button type="button" class="btn btn-cart" data-add="${escapeAttr(
                  product.id
                )}">Add to cart</button>`
              : `<button type="button" class="btn btn-cart is-disabled" disabled aria-disabled="true">Out of stock</button>`
          }
        </div>
      `;
      frag.appendChild(card);
    });
    els.grid.appendChild(frag);
  }

  function renderCart() {
    const entries = cartEntries();
    const count = cartItemCount();

    els.cartCount.textContent = String(count);
    els.cartCount.setAttribute(
      "aria-label",
      `${count} item${count === 1 ? "" : "s"} in cart`
    );
    els.cartSubtotal.textContent = formatPrice(cartSubtotal());

    els.cartItems.querySelectorAll(".cart-item").forEach((n) => n.remove());

    if (entries.length === 0) {
      els.cartEmpty.hidden = false;
      return;
    }

    els.cartEmpty.hidden = true;
    const frag = document.createDocumentFragment();

    entries.forEach(({ product, qty }) => {
      const row = document.createElement("div");
      row.className = "cart-item";
      row.dataset.productId = product.id;
      row.innerHTML = `
        <img class="cart-item-image" src="${escapeAttr(
          product.image
        )}" alt="" width="72" height="72" />
        <div class="cart-item-info">
          <p class="cart-item-name">${escapeHtml(product.name)}</p>
          <p class="cart-item-price">${formatPrice(product.price)} each</p>
          <div class="cart-item-actions">
            <div class="qty-control" role="group" aria-label="Quantity for ${escapeAttr(
              product.name
            )}">
              <button type="button" class="qty-btn" data-qty-dec="${escapeAttr(
                product.id
              )}" aria-label="Decrease quantity">−</button>
              <span class="qty-value" aria-live="polite">${qty}</span>
              <button type="button" class="qty-btn" data-qty-inc="${escapeAttr(
                product.id
              )}" aria-label="Increase quantity" ${
                qty >= product.stock ? "disabled" : ""
              }>+</button>
            </div>
            <button type="button" class="remove-btn" data-remove="${escapeAttr(
              product.id
            )}">Remove</button>
          </div>
        </div>
      `;
      frag.appendChild(row);
    });

    els.cartItems.appendChild(frag);
  }

  function addToCart(id) {
    const product = products.find((p) => p.id === id);
    if (!product || !inStock(product)) return;
    const next = (cart[id] || 0) + 1;
    if (next > product.stock) {
      showToast(`Only ${product.stock} in stock`);
      return;
    }
    cart[id] = next;
    saveCart();
    renderCart();
    showToast(`${product.name} added · Qty ${cart[id]}`);
  }

  function setQty(id, qty) {
    const product = products.find((p) => p.id === id);
    if (!product || qty <= 0) {
      delete cart[id];
    } else {
      cart[id] = Math.min(qty, product.stock);
      if (cart[id] <= 0) delete cart[id];
    }
    saveCart();
    renderCart();
  }

  function showToast(message) {
    els.toast.hidden = false;
    els.toast.textContent = message;
    requestAnimationFrame(() => els.toast.classList.add("is-visible"));
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
      els.toast.classList.remove("is-visible");
      setTimeout(() => {
        els.toast.hidden = true;
      }, 350);
    }, 1800);
  }

  function getFocusable(container) {
    return [
      ...container.querySelectorAll(
        'button:not([disabled]), [href], input:not([disabled]), select, textarea, [tabindex]:not([tabindex="-1"])'
      ),
    ].filter((el) => !el.hasAttribute("hidden") && el.offsetParent !== null);
  }

  function openCart() {
    lastFocus = document.activeElement;
    els.cartDrawer.hidden = false;
    els.cartBackdrop.hidden = false;
    void els.cartDrawer.offsetWidth;
    els.cartDrawer.classList.add("is-open");
    els.cartOpen.setAttribute("aria-expanded", "true");
    document.body.classList.add("cart-open");
    els.cartClose.focus();
  }

  function closeCart() {
    els.cartDrawer.classList.remove("is-open");
    els.cartOpen.setAttribute("aria-expanded", "false");
    document.body.classList.remove("cart-open");
    setTimeout(() => {
      els.cartDrawer.hidden = true;
      els.cartBackdrop.hidden = true;
      if (lastFocus && typeof lastFocus.focus === "function") {
        lastFocus.focus();
      } else {
        els.cartOpen.focus();
      }
    }, 320);
  }

  function clearAllFilters() {
    activeCategory = "all";
    searchQuery = "";
    els.search.value = "";
    syncFilterChips();
    renderProducts();
    els.search.focus();
  }

  function syncFilterChips() {
    els.filters.querySelectorAll(".filter-chip").forEach((btn) => {
      const isActive = btn.dataset.category === activeCategory;
      btn.classList.toggle("is-active", isActive);
      btn.setAttribute("aria-pressed", String(isActive));
    });
  }

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function escapeAttr(str) {
    return escapeHtml(str).replace(/'/g, "&#39;");
  }

  async function loadLiveCatalog() {
    try {
      const res = await fetch(API_PRODUCTS, { credentials: "same-origin" });
      if (!res.ok) return;
      const data = await res.json();
      if (data?.ok && Array.isArray(data.products) && data.products.length) {
        products = normalizeProducts(data.products);
        pruneCartToStock();
        renderProducts();
        renderCart();
      }
    } catch {
      // Keep static fallback from products.js
    }
  }

  els.grid.addEventListener("click", (e) => {
    const btn = e.target.closest("[data-add]");
    if (!btn || btn.disabled) return;
    addToCart(btn.dataset.add);
  });

  els.filters.addEventListener("click", (e) => {
    const btn = e.target.closest(".filter-chip");
    if (!btn) return;
    activeCategory = btn.dataset.category || "all";
    syncFilterChips();
    renderProducts();
  });

  els.search.addEventListener("input", () => {
    searchQuery = els.search.value;
    renderProducts();
  });

  els.searchForm.addEventListener("submit", (e) => {
    e.preventDefault();
    searchQuery = els.search.value;
    renderProducts();
    document.getElementById("catalog")?.scrollIntoView({ behavior: "smooth" });
  });

  els.clearFilters.addEventListener("click", clearAllFilters);

  els.cartOpen.addEventListener("click", openCart);
  els.cartClose.addEventListener("click", closeCart);
  els.cartBackdrop.addEventListener("click", closeCart);

  els.cartItems.addEventListener("click", (e) => {
    const inc = e.target.closest("[data-qty-inc]");
    const dec = e.target.closest("[data-qty-dec]");
    const remove = e.target.closest("[data-remove]");

    if (inc) {
      setQty(inc.dataset.qtyInc, (cart[inc.dataset.qtyInc] || 0) + 1);
      return;
    }
    if (dec) {
      setQty(dec.dataset.qtyDec, (cart[dec.dataset.qtyDec] || 0) - 1);
      return;
    }
    if (remove) {
      setQty(remove.dataset.remove, 0);
    }
  });

  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && !els.cartDrawer.hidden) {
      e.preventDefault();
      closeCart();
      return;
    }

    if (e.key !== "Tab" || els.cartDrawer.hidden) return;
    const focusables = getFocusable(els.cartDrawer);
    if (focusables.length === 0) return;
    const first = focusables[0];
    const last = focusables[focusables.length - 1];
    if (e.shiftKey && document.activeElement === first) {
      e.preventDefault();
      last.focus();
    } else if (!e.shiftKey && document.activeElement === last) {
      e.preventDefault();
      first.focus();
    }
  });

  renderProducts();
  renderCart();
  loadLiveCatalog();
})();
