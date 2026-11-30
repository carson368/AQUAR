// AQUAR Fresh: homepage script
// Shows the products from the database and sends visitors to the real ordering flow.

const $ = (selector) => document.querySelector(selector);
const money = (n) => "KSh " + Number(n).toLocaleString("en-KE");
const esc = (value) =>
  String(value ?? "").replace(/[&<>"']/g, (ch) => ({
    "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
  }[ch]));

const BOTTLE_STYLES = ["large", "", "small"]; // look of the mini bottle on each card

// Go to the dashboard (it asks for login first if needed).
// If a product was chosen, remember it so the dashboard can add it to the cart.
function goOrder(productId) {
  if (productId !== undefined) {
    localStorage.setItem("aquarPendingProduct", String(productId));
  }
  window.location.href = "pages/customer-dashboard.html";
}

function renderProducts(products) {
  $("#productGrid").innerHTML = products
    .map(
      (p, i) => `
      <article class="product-card">
        <div class="product-visual">
          <span class="product-tag">${esc(p.tag)}</span>
          <div class="mini-bottle ${BOTTLE_STYLES[i] ?? ""}"></div>
        </div>
        <div class="product-info">
          <div>
            <h3>${esc(p.name)}</h3>
            <p>${esc(p.size)} · Drinking water</p>
          </div>
          <div class="price">${money(p.price)}<small> / unit</small></div>
        </div>
        <div class="product-bottom">
          <span>Available to order</span>
          <button class="add-button" data-add="${Number(p.id)}">Add to order +</button>
        </div>
      </article>`
    )
    .join("");
}

async function loadProducts() {
  const grid = $("#productGrid");
  if (!grid) return;

  try {
    const response = await fetch("API/index.php?route=products");
    if (!response.ok) throw new Error("Request failed");
    const products = await response.json();

    if (!products.length) {
      grid.innerHTML = "<p>No products are available right now. Please check back soon.</p>";
      return;
    }
    renderProducts(products);
  } catch (error) {
    console.error("AQUAR products error:", error);
    grid.innerHTML = "<p>We couldn't load our water options. Please refresh the page.</p>";
  }
}

// One listener for all "Add to order" buttons
$("#productGrid")?.addEventListener("click", (event) => {
  const button = event.target.closest("[data-add]");
  if (button) goOrder(button.dataset.add);
});

// "Place an order" in the How It Works section
$("#howOrder")?.addEventListener("click", () => goOrder());

loadProducts();