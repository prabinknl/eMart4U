(() => {
  const API = {
    me: "/api/me.php",
    login: "/api/login.php",
    logout: "/api/logout.php",
    products: "/api/products.php",
  };

  async function api(url, options = {}) {
    const res = await fetch(url, {
      credentials: "same-origin",
      ...options,
      headers: {
        ...(options.body instanceof FormData
          ? {}
          : { "Content-Type": "application/json" }),
        ...(options.headers || {}),
      },
    });
    let data = null;
    try {
      data = await res.json();
    } catch {
      data = { ok: false, error: "Invalid server response." };
    }
    if (!res.ok) {
      const err = new Error(data?.error || `Request failed (${res.status})`);
      err.status = res.status;
      err.data = data;
      throw err;
    }
    return data;
  }

  function formatPrice(n) {
    return `Rs. ${Number(n || 0).toLocaleString("en-NP")}`;
  }

  function showToast(message) {
    const el = document.getElementById("toast");
    if (!el) return;
    el.hidden = false;
    el.textContent = message;
    requestAnimationFrame(() => el.classList.add("is-visible"));
    clearTimeout(showToast._t);
    showToast._t = setTimeout(() => {
      el.classList.remove("is-visible");
      setTimeout(() => {
        el.hidden = true;
      }, 280);
    }, 1800);
  }

  async function requireAuthOrRedirect() {
    try {
      const data = await api(API.me);
      if (!data.authenticated) {
        location.replace("../login.html");
        return null;
      }
      return data.owner;
    } catch {
      location.replace("../login.html");
      return null;
    }
  }

  function initLogin() {
    const form = document.getElementById("login-form");
    const error = document.getElementById("login-error");
    const submit = document.getElementById("login-submit");

    api(API.me)
      .then((data) => {
        if (data.authenticated) location.replace("products/");
      })
      .catch(() => {});

    form.addEventListener("submit", async (e) => {
      e.preventDefault();
      error.hidden = true;
      submit.disabled = true;
      try {
        await api(API.login, {
          method: "POST",
          body: JSON.stringify({
            email: document.getElementById("email").value.trim(),
            password: document.getElementById("password").value,
          }),
        });
        location.href = "products/";
      } catch (err) {
        error.textContent = err.message || "Login failed.";
        error.hidden = false;
        submit.disabled = false;
      }
    });
  }

  function initProducts() {
    const listEl = document.getElementById("product-list");
    const emptyEl = document.getElementById("empty-note");
    const metaEl = document.getElementById("results-meta");
    const searchInput = document.getElementById("q");
    const ownerChip = document.getElementById("owner-chip");
    const logoutBtn = document.getElementById("logout-btn");

    const drawer = document.getElementById("product-drawer");
    const backdrop = document.getElementById("drawer-backdrop");
    const drawerClose = document.getElementById("drawer-close");
    const form = document.getElementById("product-form");
    const formError = document.getElementById("form-error");
    const photoInput = document.getElementById("photo-input");
    const photoPreview = document.getElementById("photo-preview");
    const saveBtn = document.getElementById("save-btn");

    let products = [];
    let query = "";
    let selectedFile = null;
    let previewUrl = null;

    requireAuthOrRedirect().then((owner) => {
      if (!owner) return;
      ownerChip.textContent = owner.name || owner.email;
      loadProducts();
    });

    logoutBtn.addEventListener("click", async () => {
      try {
        await api(API.logout, { method: "POST", body: "{}" });
      } catch {
        /* still leave */
      }
      location.replace("../login.html");
    });

    let searchTimer = null;
    searchInput.addEventListener("input", () => {
      clearTimeout(searchTimer);
      searchTimer = setTimeout(() => {
        query = searchInput.value.trim();
        renderList();
      }, 160);
    });

    document.getElementById("admin-search").addEventListener("submit", (e) => {
      e.preventDefault();
      query = searchInput.value.trim();
      renderList();
    });

    async function loadProducts() {
      const data = await api(API.products);
      products = data.products || [];
      renderList();
    }

    function filtered() {
      const q = query.toLowerCase();
      if (!q) return products;
      return products.filter((p) =>
        `${p.name} ${p.category} ${p.description}`.toLowerCase().includes(q)
      );
    }

    function renderList() {
      const rows = filtered();
      listEl.innerHTML = "";
      emptyEl.hidden = rows.length > 0;
      metaEl.textContent = `${rows.length} product${rows.length === 1 ? "" : "s"}`;

      const frag = document.createDocumentFragment();
      rows.forEach((p) => {
        const article = document.createElement("article");
        article.className = "product-row";
        article.dataset.id = p.id;
        article.innerHTML = `
          <div class="product-row-top">
            <img src="/${escapeAttr(p.image)}" alt="" width="64" height="64" />
            <div>
              <h2>${escapeHtml(p.name)}</h2>
              <p class="meta">${escapeHtml(p.category)} · ${formatPrice(p.price)}</p>
            </div>
            <button type="button" class="btn btn-secondary btn-tiny" data-open="${escapeAttr(
              p.id
            )}">Edit</button>
          </div>
          <div class="product-row-fields">
            <label class="field">
              <span>Price (NPR)</span>
              <input type="number" inputmode="numeric" min="0" step="1" data-price="${escapeAttr(
                p.id
              )}" value="${p.price}" />
            </label>
            <label class="field">
              <span>Stock</span>
              <input type="number" inputmode="numeric" min="0" step="1" data-stock="${escapeAttr(
                p.id
              )}" value="${p.stock}" />
            </label>
            <button type="button" class="btn btn-primary btn-tiny" data-quick="${escapeAttr(
              p.id
            )}">Update</button>
          </div>
        `;
        frag.appendChild(article);
      });
      listEl.appendChild(frag);
    }

    listEl.addEventListener("click", async (e) => {
      const openBtn = e.target.closest("[data-open]");
      const quickBtn = e.target.closest("[data-quick]");
      if (openBtn) {
        openDrawer(openBtn.dataset.open);
        return;
      }
      if (!quickBtn) return;

      const id = quickBtn.dataset.quick;
      const row = quickBtn.closest(".product-row");
      const price = Number(row.querySelector(`[data-price="${CSS.escape(id)}"]`).value);
      const stock = Number(row.querySelector(`[data-stock="${CSS.escape(id)}"]`).value);
      quickBtn.disabled = true;
      try {
        const data = await api(API.products, {
          method: "POST",
          body: JSON.stringify({ id, price, stock }),
        });
        upsertLocal(data.product);
        renderList();
        showToast("Price & stock saved");
      } catch (err) {
        showToast(err.message || "Update failed");
      } finally {
        quickBtn.disabled = false;
      }
    });

    function upsertLocal(product) {
      const i = products.findIndex((p) => p.id === product.id);
      if (i >= 0) products[i] = product;
      else products.push(product);
    }

    function openDrawer(id) {
      const product = products.find((p) => p.id === id);
      if (!product) return;
      selectedFile = null;
      if (previewUrl) {
        URL.revokeObjectURL(previewUrl);
        previewUrl = null;
      }
      document.getElementById("edit-id").value = product.id;
      document.getElementById("edit-name").value = product.name;
      document.getElementById("edit-description").value = product.description || "";
      document.getElementById("edit-price").value = String(product.price);
      document.getElementById("edit-stock").value = String(product.stock);
      photoPreview.src = "/" + product.image;
      photoInput.value = "";
      formError.hidden = true;
      drawer.hidden = false;
      backdrop.hidden = false;
      void drawer.offsetWidth;
      drawer.classList.add("is-open");
      document.body.classList.add("drawer-open");
      document.getElementById("edit-name").focus();
    }

    function closeDrawer() {
      drawer.classList.remove("is-open");
      document.body.classList.remove("drawer-open");
      setTimeout(() => {
        drawer.hidden = true;
        backdrop.hidden = true;
      }, 280);
      if (previewUrl) {
        URL.revokeObjectURL(previewUrl);
        previewUrl = null;
      }
      selectedFile = null;
    }

    drawerClose.addEventListener("click", closeDrawer);
    backdrop.addEventListener("click", closeDrawer);
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape" && !drawer.hidden) closeDrawer();
    });

    photoInput.addEventListener("change", () => {
      const file = photoInput.files && photoInput.files[0];
      if (!file) return;
      selectedFile = file;
      if (previewUrl) URL.revokeObjectURL(previewUrl);
      previewUrl = URL.createObjectURL(file);
      photoPreview.src = previewUrl;
    });

    form.addEventListener("submit", async (e) => {
      e.preventDefault();
      formError.hidden = true;
      saveBtn.disabled = true;

      const id = document.getElementById("edit-id").value;
      const fd = new FormData();
      fd.append("id", id);
      fd.append("name", document.getElementById("edit-name").value.trim());
      fd.append(
        "description",
        document.getElementById("edit-description").value.trim()
      );
      fd.append("price", document.getElementById("edit-price").value);
      fd.append("stock", document.getElementById("edit-stock").value);
      if (selectedFile) fd.append("photo", selectedFile);

      try {
        const data = await api(API.products, { method: "POST", body: fd });
        upsertLocal(data.product);
        renderList();
        closeDrawer();
        showToast("Product saved");
      } catch (err) {
        formError.textContent = err.message || "Save failed.";
        formError.hidden = false;
      } finally {
        saveBtn.disabled = false;
      }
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

  window.AdminApp = { initLogin, initProducts };
})();
