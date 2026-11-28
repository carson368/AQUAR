const PRODUCTS = [
  {
    id: "p1",
    name: "Refill Water",
    size: "20 L",
    price: 100,
    description: "Clean refilled drinking water for your 20 L container.",
    tag: "EVERYDAY ESSENTIAL",
    visual: "large",
  },
  {
    id: "p2",
    name: "Refill Water",
    size: "10 L",
    price: 60,
    description: "A convenient refill for smaller households and daily use.",
    tag: "EASY TO CARRY",
    visual: "",
  },
  {
    id: "p3",
    name: "Bottled Water",
    size: "5 L",
    price: 180,
    description: "Sealed 5 L bottled drinking water, ready to go.",
    tag: "ON THE GO",
    visual: "small",
  },
];
const STATUSES = [
  "Awaiting payment",
  "Confirmed",
  "Preparing",
  "Out for delivery",
  "Delivered",
  "Cancelled",
];
const state = {
  cart: {},
  orders: [
    {
      id: "AQ-1042",
      customer: "Demo Customer",
      product: "Refill Water · 20 L",
      quantity: 2,
      total: 200,
      destination: "Main Campus Hostel",
      payment: "Cash",
      status: "Preparing",
    },
    {
      id: "AQ-1039",
      customer: "Amina",
      product: "Refill Water · 10 L",
      quantity: 1,
      total: 60,
      destination: "Student Centre",
      payment: "M-Pesa",
      status: "Out for delivery",
    },
  ],
  user: null,
  role: "Customer",
  selectedRole: "Customer",
};
const $ = (s) => document.querySelector(s);
const money = (n) => "KSh " + Number(n).toLocaleString("en-KE");
function save() {
  localStorage.setItem(
    "aquarFreshState",
    JSON.stringify({
      orders: state.orders,
      cart: state.cart,
      user: state.user,
      role: state.role,
    }),
  );
}
function load() {
  try {
    const d = JSON.parse(localStorage.getItem("aquarFreshState"));
    if (d) {
      state.orders = d.orders || state.orders;
      state.cart = d.cart || {};
      state.user = d.user || null;
      state.role = d.role || "Customer";
    }
  } catch (e) {}
}
function toast(msg) {
  const t = $("#toast");
  t.textContent = msg;
  t.classList.add("show");
  setTimeout(() => t.classList.remove("show"), 2400);
}
function renderProducts() {
  $("#productGrid").innerHTML = PRODUCTS.map(
    (p) =>
      `<article class="product-card"><div class="product-visual"><span class="product-tag">${p.tag}</span><div class="mini-bottle ${p.visual}"></div></div><div class="product-info"><div><h3>${p.name}</h3><p>${p.size} · Drinking water</p></div><div class="price">${money(p.price)}<small> / unit</small></div></div><div class="product-bottom"><span>Available to order</span><button class="add-button" data-add="${p.id}">Add to order +</button></div></article>`,
  ).join("");
  document.querySelectorAll("[data-add]").forEach(
    (b) =>
      (b.onclick = () => {
        state.cart[b.dataset.add] = (state.cart[b.dataset.add] || 0) + 1;
        save();
        openCart();
      }),
  );
}
function showModal(html) {
  $("#modalContent").innerHTML = html;
  $("#modalBackdrop").classList.remove("hidden");
}
function closeModal() {
  $("#modalBackdrop").classList.add("hidden");
}
function openCart() {
  const entries = Object.entries(state.cart).filter(([, q]) => q > 0);
  if (!entries.length) {
    showModal(
      `<h2>Your order</h2><p class="modal-sub">Your basket is empty. Add a water option to get started.</p><button class="button modal-submit" id="continueShopping">Explore water</button>`,
    );
    $("#continueShopping").onclick = () => {
      closeModal();
      $("#products").scrollIntoView({ behavior: "smooth" });
    };
    return;
  }
  const total = entries.reduce(
    (s, [id, q]) => s + PRODUCTS.find((p) => p.id === id).price * q,
    0,
  );
  showModal(
    `<h2>Your order</h2><p class="modal-sub">Review your water selection before checkout.</p><div>${entries
      .map(([id, q]) => {
        const p = PRODUCTS.find((x) => x.id === id);
        return `<div class="cart-line"><div><strong>${p.name} · ${p.size}</strong><div style="color:#819398;margin-top:4px">${money(p.price)} each</div></div><div class="qty-controls"><button data-minus="${id}">−</button><b>${q}</b><button data-plus="${id}">+</button></div></div>`;
      })
      .join(
        "",
      )}</div><div class="total-line"><span>Total</span><span>${money(total)}</span></div><button class="button modal-submit" id="checkoutBtn">Continue to checkout ↗</button>`,
  );
  document.querySelectorAll("[data-minus]").forEach(
    (b) =>
      (b.onclick = () => {
        const id = b.dataset.minus;
        state.cart[id]--;
        if (state.cart[id] <= 0) delete state.cart[id];
        save();
        openCart();
      }),
  );
  document.querySelectorAll("[data-plus]").forEach(
    (b) =>
      (b.onclick = () => {
        state.cart[b.dataset.plus]++;
        save();
        openCart();
      }),
  );
  $("#checkoutBtn").onclick = checkout;
}
function checkout() {
  const entries = Object.entries(state.cart).filter(([, q]) => q > 0);
  const total = entries.reduce(
    (s, [id, q]) => s + PRODUCTS.find((p) => p.id === id).price * q,
    0,
  );
  showModal(
    `<h2>Delivery details</h2><p class="modal-sub">Where should we bring your AQUAR Fresh order?</p><form id="checkoutForm"><div class="field"><label for="customerName">Your name</label><input id="customerName" required value="${state.user?.name || ""}" placeholder="Enter your name"></div><div class="field"><label for="phone">Phone number</label><input id="phone" required placeholder="e.g. 07XX XXX XXX"></div><div class="field"><label for="destination">Delivery location</label><input id="destination" required placeholder="Estate, building, hostel or landmark"></div><div class="field"><label for="payment">Payment preference</label><select id="payment"><option>M-Pesa</option><option>Cash</option></select></div><div class="total-line"><span>Order total</span><span>${money(total)}</span></div><button class="button modal-submit" type="submit">Place order · ${money(total)}</button></form>`,
  );
  $("#checkoutForm").onsubmit = (e) => {
    e.preventDefault();
    const name = $("#customerName").value.trim(),
      payment = $("#payment").value;
    const product = entries
      .map(([id, q]) => {
        const p = PRODUCTS.find((x) => x.id === id);
        return `${p.name} · ${p.size} × ${q}`;
      })
      .join(", ");
    state.orders.unshift({
      id: "AQ-" + (1043 + state.orders.length),
      customer: name,
      phone: $("#phone").value.trim(),
      product,
      quantity: entries.reduce((s, [, q]) => s + q, 0),
      total,
      destination: $("#destination").value.trim(),
      payment,
      status: payment === "M-Pesa" ? "Awaiting payment" : "Confirmed",
    });
    state.user = { name, phone: $("#phone").value.trim() };
    state.cart = {};
    state.role = "Customer";
    save();
    showModal(
      `<div style="text-align:center;padding:14px 0"><div style="font-size:42px;color:#269a91">✓</div><h2>Order received!</h2><p class="modal-sub">Your demo order has been created. ${payment === "M-Pesa" ? "M-Pesa is selected, but live payment processing is not connected yet." : "You selected cash payment."}</p><button class="button modal-submit" id="doneOrder">View my order</button></div>`,
    );
    $("#doneOrder").onclick = () => {
      closeModal();
      openLogin("Customer", true);
    };
    toast("Your order has been created");
  };
}
function openLogin(role = "Customer", logged = false) {
  state.selectedRole = role;
  showModal(
    `<h2>${logged ? "Your account" : "Welcome to AQUAR"}</h2><p class="modal-sub">${logged ? "Your order details are ready to view." : "Sign in to access your AQUAR Fresh workspace. This is a demo sign-in."}</p>${logged ? `<div class="role-row"><button class="role-option active">Customer</button></div><button class="button modal-submit" id="goDashboard">Continue</button>` : `<div class="field"><label for="loginName">Name or email</label><input id="loginName" placeholder="Enter your name or email" required></div><div class="field"><label for="loginPassword">Password</label><input id="loginPassword" type="password" placeholder="Enter any demo password" required></div><div class="field"><label>Choose workspace</label><div class="role-row">${["Customer", "Delivery", "Admin"].map((r) => `<button type="button" class="role-option ${r === role ? "active" : ""}" data-role="${r}">${r}</button>`).join("")}</div></div><button class="button modal-submit" id="loginBtn">Sign in ↗</button><p class="modal-sub" style="margin:12px 0 0">Demo only: any non-empty name and password will work.</p>`}`,
  );
  document.querySelectorAll("[data-role]").forEach(
    (b) =>
      (b.onclick = () => {
        state.selectedRole = b.dataset.role;
        document
          .querySelectorAll("[data-role]")
          .forEach((x) => x.classList.toggle("active", x === b));
      }),
  );
  if (logged) {
    $("#goDashboard").onclick = () => {
      closeModal();
      renderWorkspace();
    };
  } else {
    $("#loginBtn").onclick = () => {
      const name = $("#loginName").value.trim(),
        pw = $("#loginPassword").value;
      if (!name || !pw) {
        toast("Enter a name and password to continue");
        return;
      }
      state.user = { name };
      state.role = state.selectedRole;
      save();
      closeModal();
      renderWorkspace();
    };
  }
}
function renderWorkspace() {
  const role = state.role;
  let html = "";
  if (role === "Customer") {
    const own = state.orders.filter((o) => o.customer === state.user?.name);
    html = `<h2>My AQUAR orders</h2><p class="modal-sub">Welcome, ${state.user?.name || "Customer"}. Track your recent water orders here.</p>${own.length ? own.map((o) => `<div class="order-line"><div><strong>${o.id}</strong><div style="color:#819398;margin-top:5px">${o.product}<br>${o.destination}</div></div><div style="text-align:right"><strong>${money(o.total)}</strong><div class="status" style="margin-top:7px">${o.status}</div></div></div>`).join("") : `<div class="empty-state">No orders yet. Choose your water and place your first order.</div>`}<button class="button modal-submit" id="workspaceShop">Shop water</button>`;
  }
  if (role === "Admin") {
    const active = state.orders.filter(
      (o) => !["Delivered", "Cancelled"].includes(o.status),
    ).length;
    const revenue = state.orders
      .filter((o) => !["Cancelled", "Awaiting payment"].includes(o.status))
      .reduce((s, o) => s + o.total, 0);
    html = `<h2>Business overview</h2><p class="modal-sub">AQUAR Fresh operations · Demo dashboard</p><div class="dashboard-stats"><div class="stat"><small>Active orders</small><b>${active}</b></div><div class="stat"><small>Recorded revenue</small><b>${money(revenue)}</b></div><div class="stat"><small>Products</small><b>3</b></div></div><h3 style="font:700 14px Manrope;color:#073b4c">Manage orders</h3>${state.orders.map((o) => `<div class="order-line"><div><strong>${o.id} · ${o.customer}</strong><div style="color:#819398;margin-top:5px">${o.product}<br>${o.destination}</div></div><div style="text-align:right"><select data-status="${o.id}" style="max-width:140px;padding:7px;border:1px solid #dce9e6;border-radius:6px;font-size:10px">${STATUSES.map((s) => `<option ${s === o.status ? "selected" : ""}>${s}</option>`).join("")}</select><div style="font-weight:700;color:#073b4c;margin-top:7px">${money(o.total)}</div></div></div>`).join("")}`;
  }
  if (role === "Delivery") {
    const assigned = state.orders.filter((o) =>
      ["Confirmed", "Preparing", "Out for delivery"].includes(o.status),
    );
    html = `<h2>Assigned deliveries</h2><p class="modal-sub">Update the delivery progress for active orders.</p>${assigned.length ? assigned.map((o) => `<div class="order-line"><div><strong>${o.id} · ${o.customer}</strong><div style="color:#819398;margin-top:5px">${o.product}<br>⌖ ${o.destination}</div></div><div style="text-align:right"><span class="status">${o.status}</span><button class="add-button" style="display:block;margin-top:9px" data-deliver="${o.id}">${o.status === "Out for delivery" ? "Mark delivered" : "Start delivery"}</button></div></div>`).join("") : `<div class="empty-state">No active deliveries.</div>`}`;
  }
  showModal(html);
  document.querySelectorAll("[data-status]").forEach(
    (s) =>
      (s.onchange = () => {
        const o = state.orders.find((x) => x.id === s.dataset.status);
        o.status = s.value;
        save();
        renderWorkspace();
      }),
  );
  document.querySelectorAll("[data-deliver]").forEach(
    (b) =>
      (b.onclick = () => {
        const o = state.orders.find((x) => x.id === b.dataset.deliver);
        o.status =
          o.status === "Out for delivery" ? "Delivered" : "Out for delivery";
        save();
        renderWorkspace();
      }),
  );
  $("#workspaceShop")?.addEventListener("click", () => {
    closeModal();
    $("#products").scrollIntoView({ behavior: "smooth" });
  });
}
$("#modalClose")?.addEventListener("click", closeModal);
$("#modalBackdrop")?.addEventListener("click", (e) => {
  if (e.target === $("#modalBackdrop")) closeModal();
});
$("#loginOpen")?.addEventListener("click", () => {
  window.location.href = "pages/login.html";
});
$("#orderNow")?.addEventListener("click", () => {
  window.location.href = "pages/customer-dashboard.html";
});
$("#heroOrder")?.addEventListener("click", () => {
  $("#products")?.scrollIntoView({ behavior: "smooth" });
});
$("#howOrder")?.addEventListener("click", () => {
  window.location.href = "pages/customer-dashboard.html";
});
$("#mobileMenu")?.addEventListener("click", () => {
  let n = document.querySelector(".mobile-links");
  if (n) {
    n.remove();
    return;
  }
  n = document.createElement("div");
  n.className = "mobile-links";
  n.innerHTML =
    '<a href="#products">Our water</a><a href="#how">How it works</a><a href="#why">Why AQUAR</a>';
  document.querySelector(".site-header")?.after(n);
  n.querySelectorAll("a").forEach((a) =>
    a.addEventListener("click", () => n.remove()),
  );
});

load();
renderProducts();
