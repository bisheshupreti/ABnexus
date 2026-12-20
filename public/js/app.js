import { solve, parse, value } from "./numerics.js";
import { tex, richText, equationHTML, rootFormula } from "./math-ui.js";
import {
  isBlockMethod,
  supports,
  dynamicInputs,
  readDynamic,
  validateClient,
  blocksHTML,
  drawBlockGraphs,
} from "./method-ui.js";
const $ = (s, root = document) => root.querySelector(s),
  $$ = (s, root = document) => [...root.querySelectorAll(s)];
const esc = (v) =>
  String(v ?? "").replace(
    /[&<>"']/g,
    (c) =>
      ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[
        c
      ],
  );
let decimals = 6,
  precisionRepaint = () => {};
const fmt = (v) => {
  if (v === null || v === undefined) return "—";
  if (!Number.isFinite(Number(v))) return esc(v);
  const s = Number(v).toFixed(decimals);
  return /^-0(?:\.0*)?$/.test(s) ? s.slice(1) : s;
};
const num = (v) =>
  v === null || v === undefined
    ? "—"
    : `<span class="number" data-number="${Number(v)}" title="Full precision: ${esc(v)}">${fmt(v)}</span>`;
const precisionNote = () =>
  `<p class="precision-note">Showing <span class="precision-count">${decimals}</span> decimal places. Display rounding only. Calculations and grading use unrounded values; hover over a value to inspect it.</p>`;
const points = (n) =>
  Number(n).toLocaleString(undefined, { maximumFractionDigits: 2 });
const base = $("meta[name=app-base]").content,
  token = $("meta[name=csrf-token]").content,
  page = document.body.dataset.page;
const link = (p, mid) =>
  `${base}/index.php?page=${p}${mid ? `&method=${mid}` : ""}`;
let state, method, editor, toastTimer;
async function api(action, data, query = {}) {
  const params = new URLSearchParams({ action, ...query });
  let res;
  try {
    res = await fetch(`${base}/api/index.php?${params}`, {
      method: data === undefined ? "GET" : "POST",
      headers:
        data === undefined
          ? {}
          : { "Content-Type": "application/json", "X-CSRF-Token": token },
      body: data === undefined ? undefined : JSON.stringify(data),
      credentials: "same-origin",
    });
  } catch {
    throw Error("Connection lost. Reconnect and try again.");
  }
  let out;
  try {
    out = await res.json();
  } catch {
    throw Error("Unexpected server response. Check your PHP setup.");
  }
  if (!res.ok) {
    if (res.status === 401) location.href = `${base}/login.php`;
    throw Error(out.error || "Request failed.");
  }
  return out;
}
function toast(s) {
  const t = $("#toast");
  t.textContent = s;
  t.classList.add("show");
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => t.classList.remove("show"), 5000);
}
function on(selector, event, fn) {
  const el = typeof selector === "string" ? $(selector) : selector;
  if (!el) return;
  el.addEventListener(event, async (e) => {
    try {
      await fn(e);
    } catch (err) {
      toast(err.message);
    }
  });
}
async function busy(form, fn) {
  const buttons = $$("button", form);
  buttons.forEach((b) => (b.disabled = true));
  try {
    return await fn();
  } finally {
    buttons.forEach((b) => (b.disabled = false));
  }
}
function message(s, type = "info") {
  return `<div class="notice ${type}" role="status">${esc(s)}</div>`;
}
function heading(title, sub, withMethod = true) {
  const cats = [...new Set(state.methods.map((m) => m.category))];
  return `<div class="page-head"><div><p class="eyebrow">YOUR NUMERICAL METHODS WORKSPACE</p><h1>${esc(title)}</h1><p>${esc(sub)}</p></div>${
    withMethod && method
      ? `<div class="method-choice"><label class="method-select">Choose a method<select id="method">${cats
          .map(
            (cat) =>
              `<optgroup label="${esc(cat)}">${state.methods
                .filter((m) => m.category === cat)
                .map(
                  (m) =>
                    `<option value="${m.method_id}" ${m.method_id == method.method_id ? "selected" : ""}>${esc(m.name)}${m.key ? "" : " · Learn & MCQs"}</option>`,
                )
                .join("")}</optgroup>`,
          )
          .join(
            "",
          )}</select></label><div class="row between"><span class="category-caption">${esc(method.category)}</span><a class="small" href="${link("methods")}">Browse all →</a></div></div>`
      : ""
  }</div>`;
}
function render(html) {
  precisionRepaint = () => {};
  $("#app").innerHTML = html;
  $("#app").setAttribute("aria-busy", "false");
  on("#method", "change", (e) => {
    method = state.methods.find((m) => m.method_id == e.target.value);
    history.replaceState(null, "", link(page, method.method_id));
    renderPage();
  });
}
const defaults = () =>
  isBlockMethod(method)
    ? { ...method.engine.defaults, ...method.lesson_input, method: method.key }
    : {
        ...{
          method: method.key,
          equation: "x^3-x-2",
          a: 1,
          b: 2,
          x0: 1.5,
          derivative: "",
          tolerance: 1e-6,
          max_iterations: 100,
        },
        ...(method.lesson_input || {}),
        method: method.key,
        derivative: "",
      };
function inputs(q = defaults(), max = 200) {
  if (isBlockMethod(method)) return dynamicInputs(method.engine, q);
  return `<label>Equation f(x) = 0<input name="equation" required maxlength="240" value="${esc(q.equation)}" spellcheck="false" autocomplete="off"></label><p class="syntax">Write <code>2*x</code>, <code>x^3</code>, <code>cos(x)</code>.<br>Functions: sin, cos, tan, asin, acos, atan, sqrt, log/ln, exp, abs. Constants: pi, e. Angles use radians; log is natural.</p>${method.key === "newton" ? `<label>Starting value x₀<input name="x0" type="number" step="any" required value="${esc(q.x0 ?? 1.5)}"></label><label>Derivative f′(x) · optional<input name="derivative" maxlength="240" value="${esc(q.derivative ?? "")}" placeholder="Leave blank for automatic derivative" spellcheck="false"></label>` : `<div class="field-grid"><label>Lower a<input name="a" type="number" step="any" required value="${esc(q.a ?? 1)}"></label><label>Upper b<input name="b" type="number" step="any" required value="${esc(q.b ?? 2)}"></label></div>`}<div class="field-grid"><label>Tolerance<input name="tolerance" type="number" step="any" min="0.000000000001" max="0.1" required value="${esc(q.tolerance ?? 1e-6)}"></label><label>Max iterations<input name="max_iterations" type="number" min="1" max="${max}" step="1" required value="${Math.min(max, q.max_iterations ?? 100)}"></label></div>`;
}
function formInput(form) {
  if (isBlockMethod(method))
    return { ...readDynamic(form, method.engine), method: method.key };
  const q = Object.fromEntries(new FormData(form));
  q.method = method.key;
  return q;
}
function columnMath(c, key = method?.key, labels = null) {
  if (labels?.[c]) return tex(labels[c]);
  const names = {
    a: "a",
    b: "b",
    fa: "f(a)",
    fb: "f(b)",
    x: key === "newton" ? "x_{n-1}" : "x_n",
    fx: key === "newton" ? "f(x_{n-1})" : "f(x_n)",
    dfx: "f^{\\prime}(x_{n-1})",
    x_next: "x_n",
    fx_next: "f(x_n)",
    error: "\\varepsilon",
  };
  return tex(names[c] || c);
}
function stoppingNotice(r) {
  if (r.input?.tolerance === undefined) return "";
  return `<div class="precision-explainer"><strong>Display digits and stopping accuracy are different.</strong><p>Decimal places only round what you see. The calculation continues with unrounded values until the residual and error tests pass at tolerance <code>${esc(r.input.tolerance)}</code>, an exact zero is found, or the iteration limit <strong>${r.input.max_iterations}</strong> is reached. Identical displayed estimates do not prove convergence.</p><div class="textbook">${tex("|f(x_n)|\\leq\\tau,\\qquad \\varepsilon_n\\leq\\tau\\max(1,|x_n|)", true)}</div></div>`;
}
function table(r, id = "") {
  const key = r.method || r.input?.method,
    estimateKey = key === "newton" ? "x_next" : "x",
    root = ["bisection", "newton", "false_position"].includes(key),
    values = root ? r.rows.map((row) => row[estimateKey]) : [];
  return `<div class="result-table-block" data-estimates="${esc(JSON.stringify(values))}">${root ? `<div class="rounding-toolbar"><p class="rounding-note" aria-live="polite"></p><button type="button" class="btn tiny" data-full-precision aria-pressed="false">Show full precision</button></div>` : ""}<div class="table-wrap"><table ${id ? `id="${id}"` : ""}><thead><tr><th>n</th>${r.columns.map((c) => `<th>${columnMath(c, key)}</th>`).join("")}</tr></thead><tbody>${r.rows.map((row, i) => `<tr data-n="${row.n}"><td>${row.n}</td>${r.columns.map((c) => `<td ${root && c === estimateKey ? `data-estimate-index="${i}"` : ""}>${num(row[c])}</td>`).join("")}</tr>`).join("")}</tbody></table></div></div>`;
}
function refreshRoundingNotes() {
  $$(".result-table-block").forEach((block) => {
    const values = JSON.parse(block.dataset.estimates || "[]"),
      full = block.dataset.full === "true";
    const repeated = values.map(
      (v, i) => i > 0 && v !== values[i - 1] && fmt(v) === fmt(values[i - 1]),
    );
    const count = repeated.filter(Boolean).length,
      note = $(".rounding-note", block);
    if (note)
      note.textContent = full
        ? "Full stored precision is shown in this table. Changing display digits does not change the calculation."
        : count
          ? `${count} successive estimates look unchanged at ${decimals} decimal places. Highlighted values differ internally; stopping still uses tolerance, not matching displayed digits.`
          : `Showing ${decimals} decimal places. Iterations stop using tolerance, not display rounding.`;
    $$("[data-estimate-index]", block).forEach((cell) => {
      const same = !full && repeated[Number(cell.dataset.estimateIndex)];
      cell.classList.toggle("rounded-repeat", same);
      cell.title = same
        ? "Rounded like the previous estimate; internal values differ."
        : "";
    });
    if (full)
      $$("[data-number]", block).forEach(
        (n) => (n.textContent = n.dataset.number),
      );
  });
}
document.addEventListener("click", (e) => {
  const b = e.target.closest("[data-full-precision]");
  if (!b) return;
  const block = b.closest(".result-table-block"),
    full = block.dataset.full !== "true";
  block.dataset.full = String(full);
  b.setAttribute("aria-pressed", String(full));
  b.textContent = full ? "Use selected decimal places" : "Show full precision";
  $$("[data-number]", block).forEach(
    (n) => (n.textContent = full ? n.dataset.number : fmt(n.dataset.number)),
  );
  refreshRoundingNotes();
});
const blockViews = new Map();
function drawBlocks(r, target) {
  blockViews.set(target, r);
  drawBlockGraphs(r, target, decimals);
}
function refreshBlockViews() {
  for (const [target, r] of blockViews) {
    if (!target.isConnected) blockViews.delete(target);
    else drawBlockGraphs(r, target, decimals);
  }
}
function scoreLines() {
  const names = {
    SOLVER_RUN: "Solver",
    PRACTICE_ATTEMPT: "MCQs",
    ITERATION_ATTEMPT: "Iteration practice",
    CODE_SUBMISSION: "Code lab",
  };
  return `<div class="score-lines">${Object.entries(names)
    .map(
      ([k, v]) =>
        `<div><span>${v}</span><strong>${points(state.stats.breakdown.find((b) => b.event_type === k)?.points ?? 0)} pts</strong></div>`,
    )
    .join("")}</div>`;
}
async function refresh() {
  const fresh = await api("bootstrap");
  state = fresh;
  method =
    state.methods.find((m) => m.method_id == method?.method_id) ||
    state.methods[0];
}
function methodCard(m, i) {
  const p = state.progress.find((p) => p.method_id == m.method_id) || {},
    pct = Number(p.completion_percentage || 0),
    milestones = [
      ["learn_completed", "Learn"],
      ...(supports(m, "solver") ? [["solver_used", "Solve"]] : []),
      ["practice_completed", supports(m, "iteration") ? "Practise" : "MCQs"],
      ...(supports(m, "code") ? [["code_submitted", "Code"]] : []),
    ];
  return `<article class="card method-card"><div class="row between"><span class="method-number">${String(i + 1).padStart(2, "0")}</span><span class="badge">${pct}% complete</span></div><p class="category-caption">${esc(m.category)}</p><h3>${esc(m.name)}</h3><p>${m.key === "newton" ? "Follow the tangent to a root." : m.key === "bisection" ? "Narrow the interval, one half at a time." : m.key === "false_position" ? "Keep the bracket. Follow the secant." : m.engine?.presentation === "blocks" ? "Explore a direct solution, worked steps and its graph." : "Build understanding through lessons and concept questions."}</p><div class="progress-track"><span style="width:${pct}%"></span></div><div class="milestones">${milestones.map(([k, l]) => `<span class="${p[k] == 1 ? "complete" : ""}">${p[k] == 1 ? "✓" : "○"} ${l}</span>`).join("")}</div><a class="btn wide" href="${link("learn", m.method_id)}">Open method →</a></article>`;
}
function dashboard() {
  const s = state.stats,
    percent = state.methods.length
      ? Math.round(
          state.methods.reduce(
            (n, m) =>
              n +
              Number(
                state.progress.find((p) => p.method_id == m.method_id)
                  ?.completion_percentage || 0,
              ),
            0,
          ) / state.methods.length,
        )
      : 0;
  const featured = [...state.methods]
    .sort((a, b) => Number(b.is_featured) - Number(a.is_featured))
    .slice(0, 4);
  render(
    heading(
      `Welcome, ${state.user.name.split(" ")[0]}.`,
      "A little practice. A clearer understanding.",
      false,
    ) +
      `<div class="stack"><section class="card hero"><div><p class="eyebrow">MAKE THE NEXT ITERATION COUNT</p><h2>From a formula to a working solution.</h2><p>Explore a method, calculate a root, then put it into practice. Your progress follows you through every step.</p><a class="btn" href="${link("methods")}">Explore the methods <span>→</span></a></div><div class="hero-art" aria-hidden="true">${tex("f(x)=x^3-x-2")}<span class="hero-caption">Understand the idea. See every step.</span></div></section><section class="stats" aria-label="Your statistics">${[
        [s.total, "Total points", "Across all activities"],
        [
          state.user.role === "ADMIN" ? "—" : s.rank,
          "Student rank",
          "Equal scores share a rank",
        ],
        [s.solved, "Successful solver runs", "Saved to your history"],
        [
          percent + "%",
          "Overall progress",
          s.attempts + " practice & code attempts",
        ],
      ]
        .map(
          ([n, l, h]) =>
            `<div class="card stat"><div class="label">${l}</div><strong>${typeof n === "number" ? points(n) : n}</strong><div class="hint">${h}</div></div>`,
        )
        .join(
          "",
        )}</section><section><div class="section-head"><h2>Your methods</h2><a class="btn navy" href="${link("methods")}">View all ${state.methods.length} methods →</a></div><div class="method-grid overview-methods">${featured.map(methodCard).join("") || '<p class="muted">No methods have been published yet.</p>'}</div></section><div class="grid2"><section class="card"><h2>Points breakdown</h2>${scoreLines()}<a class="btn" style="margin-top:18px" href="${link("leaderboard")}">View leaderboard →</a></section><section class="card"><p class="eyebrow">YOUR NEXT STEP</p><h2>A complete learning loop.</h2><p class="small muted">Your milestones match the method: lessons and concepts, a solver where available, and coding where supported. Methods with iteration practice also require a completed practice table.</p><a class="btn primary" href="${link("methods")}">Choose a method →</a></section></div></div>`,
  );
}
function methodsPage() {
  const cats = [...new Set(state.methods.map((m) => m.category))];
  render(
    heading(
      "Explore numerical methods",
      "Find the right family, then choose your next method.",
      false,
    ) +
      `<section class="card catalogue-toolbar"><label>Find a method<input id="method-search" placeholder="Search by name or category" autocomplete="off"></label><label>Method family<select id="category-filter"><option value="">All categories</option>${cats.map((c) => `<option>${esc(c)}</option>`).join("")}</select></label></section><div id="method-categories" class="stack"></div>`,
  );
  const update = () => {
    const search = $("#method-search").value.toLowerCase(),
      category = $("#category-filter").value;
    const results = state.methods.filter(
      (m) =>
        (!category || m.category === category) &&
        (m.name + " " + m.category).toLowerCase().includes(search),
    );
    $("#method-categories").innerHTML =
      cats
        .filter((c) => results.some((m) => m.category === c))
        .map(
          (c) =>
            `<section><div class="section-head category-heading"><h2>${esc(c)}</h2><span class="badge navy">${results.filter((m) => m.category === c).length} methods</span></div><div class="method-grid">${results
              .filter((m) => m.category === c)
              .map(methodCard)
              .join("")}</div></section>`,
        )
        .join("") ||
      '<section class="card empty">No methods match your search.</section>';
  };
  update();
  on("#method-search", "input", update);
  on("#category-filter", "change", update);
}
function learn() {
  const done =
    state.progress.find((p) => p.method_id == method.method_id)
      ?.learn_completed == 1;
  render(
    heading(
      "Learn the method",
      "Understand the idea. Follow the algorithm. See it work.",
    ) +
      `<div class="stack"><div class="grid2"><section class="card lesson-intro"><p class="eyebrow">${esc(method.category)}</p><h2>${esc(method.name)}</h2><div class="formula textbook">${tex(method.formula_tex || rootFormula[method.key] || "", true)}</div><div class="lesson-text">${richText(method.theory)}</div>${method.convergence ? `<div class="notice info">${richText(method.convergence)}</div>` : ""}</section><section class="card"><div class="section-head"><h2>The algorithm</h2><span class="badge navy">Step by step</span></div><ol class="algorithm-cards">${method.algorithm
        .filter(Boolean)
        .map((step, i) => {
          const obj =
            typeof step === "string"
              ? { title: `Step ${i + 1}`, explanation: step, math: "" }
              : step;
          return `<li><span class="step-index">${i + 1}</span><div><h3>${esc(obj.title)}</h3><p>${richText(obj.explanation)}</p>${obj.math ? `<div class="step-formula">${tex(obj.math, true)}</div>` : ""}</div></li>`;
        })
        .join("")}</ol></section></div>${
        method.key
          ? `<section class="card"><div class="section-head"><div><p class="eyebrow">SEE THE METHOD IN MOTION</p><h2>Interactive walkthrough</h2></div><label class="example-choice">Example<select id="learn-example"><option value="lesson">Main lesson example</option>${method.examples
              .filter((x) => x.iteration_table?.input)
              .map(
                (x) =>
                  `<option value="${x.example_id}">${esc(x.title)}</option>`,
              )
              .join(
                "",
              )}</select></label></div><div id="learn-visual"></div></section>`
          : ""
      }<div class="grid2"><section class="card"><h2>Connect the steps</h2><div class="lesson-text">${richText(method.stepwise_explanation)}</div></section><section class="card"><h2>Where this is useful</h2>${
        method.applications
          .filter(Boolean)
          .map((s) => `<p class="application-item">${richText(s)}</p>`)
          .join("") ||
        '<p class="small muted">Applications will be added to this lesson by your administrator.</p>'
      }</section></div>${method.examples.length ? `<section class="card"><div class="section-head"><h2>Worked examples</h2><span class="badge navy">From question to solution</span></div>${precisionNote()}${method.examples.map((ex, i) => `<details ${i === 0 ? "open" : ""}><summary>${esc(ex.title)}</summary><div class="example-equation">${ex.iteration_table?.presentation === "blocks" ? esc(ex.equation) : equationHTML(ex.equation, true)}</div><div class="lesson-text">${richText(ex.description)}</div>${ex.iteration_table?.presentation === "blocks" ? `<div data-example-block="${ex.example_id}" class="stack">${blocksHTML(ex.iteration_table, { number: num, format: fmt })}</div>` : ex.iteration_table?.rows ? `<p class="small muted">${esc(inputSummary(ex.iteration_table.input))}</p>${table(ex.iteration_table)}` : ""}</details>`).join("")}</section>` : ""}${method.samples.length ? `<section class="card"><h2>From algorithm to code</h2>${method.samples.map((s) => `<details><summary>${esc(s.language)} · ${esc(s.title || "Example")}</summary><p class="small muted">${richText(s.description)}</p><pre>${esc(s.code)}</pre></details>`).join("")}</section>` : ""}<section class="card"><div class="row"><button id="mark-learn" class="btn primary" ${done ? "disabled" : ""}>${done ? "✓ Lesson completed" : "Mark lesson complete"}</button>${method.key ? `<a class="btn navy" href="${link("solver", method.method_id)}">Try the solver →</a>${supports(method, "code") ? `<a class="btn" href="${link("code", method.method_id)}">Open Code lab →</a>` : ""}` : ""}<a class="btn" href="${link("practice", method.method_id)}">Practice concepts →</a></div></section></div>`,
  );
  on("#mark-learn", "click", async () => {
    await api("learn", { method_id: method.method_id });
    await refresh();
    learn();
    toast("Learning milestone saved.");
  });
  for (const ex of method.examples) {
    const t = $(`[data-example-block="${ex.example_id}"]`);
    if (t) drawBlocks(ex.iteration_table, t);
  }
  refreshRoundingNotes();
  if (method.key) {
    const update = () => {
      const ex = method.examples.find(
        (x) => x.example_id == $("#learn-example").value,
      );
      learnGraph(
        ex?.iteration_table?.input || method.lesson_input || defaults(),
      );
    };
    update();
    on("#learn-example", "change", update);
  }
}
async function learnGraph(q) {
  const target = $("#learn-visual");
  if (isBlockMethod(method)) {
    target.innerHTML = '<p class="loading">Preparing the worked solution…</p>';
    try {
      const out = await api("preview", {
        method_id: method.method_id,
        input: q,
      });
      if (!target.isConnected) return;
      target.innerHTML =
        message(
          out.result.message,
          out.result.status === "converged" ? "info" : "warning",
        ) + blocksHTML(out.result, { number: num, format: fmt });
      drawBlocks(out.result, target);
    } catch (e) {
      if (target.isConnected) target.innerHTML = message(e.message, "error");
    }
    return;
  }
  let r;
  try {
    r = solve({ ...q, method: method.key });
  } catch (e) {
    target.innerHTML = message(e.message, "warning");
    return;
  }
  if (!r.rows.length) {
    target.innerHTML = message(r.message, "warning");
    return;
  }
  target.innerHTML =
    stoppingNotice(r) +
    `<div class="learn-graph-layout"><div><div class="example-equation">${equationHTML(q.equation, true)}</div><div id="learn-graph" class="chart learn-chart"></div><div class="row between"><button class="btn" id="learn-prev">← Previous</button><span class="small" id="learn-step-label"></span><button class="btn navy" id="learn-next">Next →</button></div><label class="chart-controls">Explore the iterations<input type="range" id="learn-slider" min="1" max="${r.rows.length}" value="1"></label></div><div class="walkthrough-panel"><span class="badge navy">Follow the calculation</span><div id="learn-step-math" class="textbook"></div><p id="learn-step-text"></p><div id="learn-step-values"></div>${precisionNote()}<p class="walkthrough-rounding" id="walkthrough-rounding"></p></div></div>`;
  const ast = parse(q.equation),
    row0 = r.rows[0],
    lo = q.method === "newton" ? Math.min(q.x0, r.root ?? q.x0) : q.a,
    hi = q.method === "newton" ? Math.max(q.x0, r.root ?? q.x0) : q.b,
    pad = Math.max((hi - lo) * 0.35, 0.5),
    xs = [],
    ys = [];
  for (let i = 0; i <= 300; i++) {
    const x = lo - pad + ((hi - lo + 2 * pad) * i) / 300;
    xs.push(x);
    try {
      ys.push(value(ast, x));
    } catch {
      ys.push(null);
    }
  }
  const chart = $("#learn-graph"),
    layout = {
      margin: { l: 45, r: 18, t: 25, b: 40 },
      paper_bgcolor: "transparent",
      plot_bgcolor: "transparent",
      font: { family: "system-ui", size: 11, color: "#52657c" },
      xaxis: { title: "x", gridcolor: "#e7edf2" },
      yaxis: { title: "f(x)", gridcolor: "#e7edf2" },
      showlegend: true,
      legend: { orientation: "h", y: 1.12 },
      uirevision: q.equation,
    },
    cfg = { responsive: true, displaylogo: false };
  let current = 1;
  const draw = () => {
    const row = r.rows[current - 1],
      prev = r.rows[current - 2],
      k = r.method === "newton" ? "x_next" : "x";
    $("#walkthrough-rounding").textContent =
      prev && row[k] !== prev[k] && fmt(row[k]) === fmt(prev[k])
        ? "This estimate rounds to the same displayed value as the previous step. Internally it changed; the tolerance tests still decide when to stop."
        : "";
    $("#learn-step-label").textContent =
      `Iteration ${current} of ${r.rows.length}`;
    $("#learn-slider").value = current;
    $("#learn-prev").disabled = current === 1;
    $("#learn-next").disabled = current === r.rows.length;
    $("#learn-step-text").textContent = stepText(r, row);
    const traces = [
      {
        x: xs,
        y: ys,
        type: "scatter",
        mode: "lines",
        name: "Function",
        line: { color: "#087e76", width: 2 },
      },
    ];
    let math;
    if (method.key === "newton") {
      const x = row.x,
        next = row.x_next,
        d = row.dfx;
      math = `x_{${current}}=${fmt(x)}-\\frac{${fmt(row.fx)}}{${fmt(d)}}=${fmt(next)}`;
      if (d !== null && d !== 0)
        traces.push({
          x: [x, next],
          y: [row.fx, 0],
          mode: "lines+markers",
          name: "Tangent",
          line: { color: "#173858", width: 2, dash: "dash" },
        });
      traces.push({
        x: [next],
        y: [0],
        mode: "markers",
        name: "Next estimate",
        marker: { color: "#d87a39", size: 11 },
      });
    } else {
      const a = row.a,
        b = row.b,
        x = row.x;
      math =
        method.key === "bisection"
          ? `x_{${current}}=\\frac{${fmt(a)}+${fmt(b)}}{2}=${fmt(x)}`
          : `x_{${current}}=${fmt(a)}-\\frac{(${fmt(row.fa)})(${fmt(b)}-${fmt(a)})}{${fmt(row.fb)}-(${fmt(row.fa)})}=${fmt(x)}`;
      traces.push({
        x: [a, b],
        y: [row.fa, row.fb],
        mode: method.key === "false_position" ? "lines+markers" : "markers",
        name: method.key === "false_position" ? "Secant" : "Bracket endpoints",
        line: { color: "#173858", dash: "dash" },
        marker: { color: "#173858", size: 8 },
      });
      traces.push({
        x: [x, x],
        y: [0, row.fx],
        mode: "lines+markers",
        name: method.key === "bisection" ? "Midpoint" : "Intercept",
        line: { color: "#d87a39", dash: "dot" },
        marker: { color: "#d87a39", size: 9 },
      });
    }
    if (row.fx === 0 && method.key === "newton")
      math = `x=${fmt(row.x)},\\quad f(x)=0`;
    $("#learn-step-math").innerHTML = tex(math, true);
    $("#learn-step-values").innerHTML =
      `<p>Current estimate: <strong>${num(method.key === "newton" ? row.x_next : row.x)}</strong></p><p>Residual: <strong>${num(Math.abs(method.key === "newton" ? row.fx_next : row.fx))}</strong></p><p>Error measure: <strong>${num(row.error)}</strong></p>`;
    const shapes =
      method.key === "bisection"
        ? [
            {
              type: "rect",
              xref: "x",
              yref: "paper",
              x0: row.a,
              x1: row.b,
              y0: 0,
              y1: 1,
              fillcolor: "#087e7614",
              line: { width: 0 },
              layer: "below",
            },
          ]
        : [];
    if (window.Plotly) {
      for (const t of traces)
        t.hovertemplate = `x: %{x:.${decimals}f}<br>y: %{y:.${decimals}f}<extra>%{fullData.name}</extra>`;
      Plotly.react(chart, traces, { ...layout, shapes }, cfg);
    }
  };
  draw();
  precisionRepaint = () => {
    if (target.isConnected && $("#learn-step-math")) draw();
  };
  on("#learn-slider", "input", (e) => {
    current = Number(e.target.value);
    draw();
  });
  on("#learn-prev", "click", () => {
    current--;
    draw();
  });
  on("#learn-next", "click", () => {
    current++;
    draw();
  });
}
const rootKeys = ["bisection", "newton", "false_position"];
const plain = (v) =>
  typeof v === "object"
    ? JSON.stringify(v)
    : String(v).replace(/\s*\n\s*/g, " ; ");
const problemLine = (q) =>
  (q?.equation !== undefined ? `${equationHTML(q.equation)} · ` : "") +
  esc(inputSummary(q));
function inputSummary(q) {
  if (q && (q.method ? !rootKeys.includes(q.method) : q.tolerance === undefined))
    return Object.entries(q)
      .filter(([k]) => k !== "method")
      .map(([k, v]) => `${k} = ${plain(v)}`)
      .join("; ");
  return q
    ? `${q.method === "newton" ? `x₀ = ${q.x0}` : `a = ${q.a}, b = ${q.b}`}; tolerance = ${q.tolerance}; limit = ${q.max_iterations}.`
    : "";
}
function solver() {
  if (!method.key) {
    render(
      heading(
        "Solver",
        "Choose a method with an installed calculation engine.",
      ) +
        message(
          "This method currently offers learning content and MCQs. Its numerical engine has not been installed.",
          "info",
        ),
    );
    return;
  }
  render(
    heading("Numerical solver", "Set your inputs and follow the solution.") +
      `<div class="solver-layout"><form id="solve-form" class="card solver-inputs"><h3>Set up your problem</h3>${inputs()}<button class="btn primary wide">Calculate & save →</button><p class="form-note">Your result and inputs are saved automatically. A first successful run earns 2 points per method.</p><div id="solve-error" class="inline-error" role="alert"></div></form><div id="solver-output" class="stack"><section class="card empty"><div class="formula">${tex(method.formula_tex || rootFormula[method.key], true)}</div><h2>Start with a question.</h2><p>Enter your inputs. The method will show its solution, working steps and supported visualizations.</p></section></div></div>`,
  );
  on("#solve-form", "submit", async (e) => {
    e.preventDefault();
    const form = e.currentTarget;
    $("#solve-error").textContent = "";
    await busy(form, async () => {
      try {
        const q = formInput(form);
        if (isBlockMethod(method)) validateClient(method.key, q);
        else solve(q);
        const out = await api("solve", {
          method_id: method.method_id,
          input: q,
        });
        showResult(out.result, $("#solver-output"));
        toast(
          out.points
            ? `Saved. +${out.points} points`
            : "Calculation saved to history.",
        );
      } catch (err) {
        $("#solve-error").textContent = err.message;
      }
    });
  });
}
function stepText(r, row) {
  if (!row) return "";
  if (r.method === "newton")
    return `Iteration ${row.n}: f(${fmt(row.x)}) = ${fmt(row.fx)} and f′(x) = ${fmt(row.dfx)}. The tangent update gives x_next = ${fmt(row.x_next)}. Its residual is ${fmt(Math.abs(row.fx_next))}; the absolute step is ${fmt(row.error)}.`;
  return `Iteration ${row.n}: begin with [${fmt(row.a)}, ${fmt(row.b)}], where f(a) = ${fmt(row.fa)} and f(b) = ${fmt(row.fb)}. The ${r.method === "bisection" ? "midpoint" : "secant intercept"} is ${fmt(row.x)} with f(x) = ${fmt(row.fx)}. ${row.fx === 0 ? "This is an exact zero." : `Keep the half whose endpoint values have opposite signs: ${Math.sign(row.fa) !== Math.sign(row.fx) ? "[a, x]" : "[x, b]"}.`} Error measure: ${fmt(row.error)}.`;
}
function showResult(r, target) {
  if (r.presentation === "blocks") {
    target.innerHTML =
      `<section class="card"><div class="section-head"><h2>Your solution</h2><span class="badge ${r.status === "converged" ? "" : "orange"}">${r.status === "converged" ? "Completed" : esc(r.status)}</span></div>${message(r.message, r.status === "converged" ? "info" : "warning")}${precisionNote()}<p class="small muted">${esc(inputSummary(r.input))}</p></section>` +
      blocksHTML(r, { number: num, format: fmt });
    drawBlocks(r, target);
    return;
  }
  target.innerHTML = `<section class="card"><div class="section-head"><h2>Your result</h2><span class="badge ${r.status === "converged" ? "" : r.status === "failed" ? "red" : "orange"}">${esc(r.status.replace("_", " "))}</span></div><div class="result-metrics"><div><small>${r.status === "converged" ? "ROOT APPROXIMATION" : "LAST ESTIMATE"}</small><strong>${num(r.root)}</strong></div><div><small>ITERATIONS</small><strong>${r.rows.length}</strong></div><div><small>|f(x)|</small><strong>${num(r.residual)}</strong></div></div>${precisionNote()}${stoppingNotice(r)}${message(r.message, r.status === "converged" ? "" : "warning")}<p class="small muted">${problemLine(r.input)}</p></section>${r.rows.length ? `<section class="card"><h3>Explore the iterations</h3><label class="chart-controls">Iteration <span id="step-number">${r.rows.length}</span> of ${r.rows.length}<input id="step-slider" aria-label="Explore iteration" type="range" min="1" max="${r.rows.length}" value="${r.rows.length}"></label><p class="step-note" id="step-note"></p><div class="chart" id="function-graph"></div><div class="grid2"><div><div class="chart-title">Root estimates</div><div class="chart" id="estimate-graph"></div></div><div><div class="chart-title">Residual and error measure</div><div class="chart" id="error-graph"></div></div></div></section><section class="card"><div class="section-head"><h3>Iteration table</h3><button class="btn" id="export-table">Download CSV</button></div><p class="small muted">${r.method === "bisection" ? "error = bracket half-width (a root-error bound when assumptions hold)." : r.method === "newton" ? "x is the old estimate; x_next is the update. error = absolute step." : "error = absolute step; first row uses the initial bracket width."}</p>${table(r, "result-table")}</section>` : ""}`;
  refreshRoundingNotes();
  if (!r.rows.length) return;
  const update = (n) => {
    $("#step-number", target).textContent = n;
    $("#step-note", target).textContent = stepText(r, r.rows[n - 1]);
    $$("#result-table tr", target).forEach((tr) =>
      tr.classList.toggle("selected", tr.dataset.n == n),
    );
    if (window.Plotly) {
      const row = r.rows[n - 1],
        x = r.method === "newton" ? row.x_next : row.x,
        y = r.method === "newton" ? row.fx_next : row.fx;
      Plotly.restyle($("#function-graph", target), { x: [[x]], y: [[y]] }, [1]);
    }
  };
  if (window.Plotly) {
    const q = r.input,
      ast = parse(q.equation),
      xs = r.rows.flatMap((v) =>
        r.method === "newton" ? [v.x, v.x_next] : [v.a, v.b],
      ),
      lo = Math.min(...xs),
      hi = Math.max(...xs),
      pad = Math.max((hi - lo) * 0.18, 0.3),
      a = lo - pad,
      b = hi + pad,
      xx = [],
      yy = [];
    for (let i = 0; i <= 300; i++) {
      const x = a + ((b - a) * i) / 300;
      xx.push(x);
      try {
        const y = value(ast, x);
        yy.push(Math.abs(y) < 1e12 ? y : null);
      } catch {
        yy.push(null);
      }
    }
    const layout = {
      margin: { l: 48, r: 15, t: 15, b: 38 },
      paper_bgcolor: "transparent",
      plot_bgcolor: "transparent",
      font: { family: "system-ui", size: 11, color: "#62767b" },
      xaxis: { title: "x", gridcolor: "#e8efec", zerolinecolor: "#b6c9c1" },
      yaxis: { gridcolor: "#e8efec", zerolinecolor: "#b6c9c1" },
      showlegend: false,
    };
    const cfg = {
      responsive: true,
      displaylogo: false,
      modeBarButtonsToRemove: ["lasso2d", "select2d"],
    };
    Plotly.newPlot(
      $("#function-graph", target),
      [
        {
          x: xx,
          y: yy,
          mode: "lines",
          name: "f(x)",
          line: { color: "#087e76", width: 2 },
          connectgaps: false,
        },
        {
          x: [r.root],
          y: [r.method === "newton" ? r.rows.at(-1).fx_next : r.rows.at(-1).fx],
          mode: "markers",
          name: "Estimate",
          marker: { color: "#dc8944", size: 10 },
        },
      ],
      layout,
      cfg,
    );
    Plotly.newPlot(
      $("#estimate-graph", target),
      [
        {
          x: r.rows.map((x) => x.n),
          y: r.rows.map((x) => (r.method === "newton" ? x.x_next : x.x)),
          mode: "lines+markers",
          line: { color: "#087e76" },
          name: "Estimate",
        },
      ],
      {
        ...layout,
        xaxis: { ...layout.xaxis, title: "Iteration" },
        yaxis: { ...layout.yaxis, title: "Estimate" },
      },
      cfg,
    );
    Plotly.newPlot(
      $("#error-graph", target),
      [
        {
          x: r.rows.map((x) => x.n),
          y: r.rows.map(
            (x) => Math.abs(r.method === "newton" ? x.fx_next : x.fx) || null,
          ),
          mode: "lines+markers",
          name: "Residual",
          line: { color: "#087e76" },
        },
        {
          x: r.rows.map((x) => x.n),
          y: r.rows.map((x) => x.error || null),
          mode: "lines+markers",
          name: "Error measure",
          line: { color: "#d87a39" },
        },
      ],
      {
        ...layout,
        showlegend: true,
        legend: { orientation: "h", y: 1.2, font: { size: 10 } },
        xaxis: { ...layout.xaxis, title: "Iteration" },
        yaxis: { ...layout.yaxis, type: "log", title: "Magnitude (log)" },
      },
      cfg,
    );
  } else
    target.insertAdjacentHTML(
      "beforeend",
      message(
        "Chart assets are missing. Restore public/vendor from the ZIP.",
        "warning",
      ),
    );
  update(r.rows.length);
  precisionRepaint = () => {
    if ($("#step-slider", target))
      update(Number($("#step-slider", target).value));
  };
  on($("#step-slider", target), "input", (e) => update(Number(e.target.value)));
  on($("#export-table", target), "click", () => {
    const text = [
      ["n", ...r.columns].join(","),
      ...r.rows.map((row) =>
        [row.n, ...r.columns.map((c) => row[c] ?? "")].join(","),
      ),
    ].join("\r\n");
    const href = URL.createObjectURL(
        new Blob([text], { type: "text/csv;charset=utf-8" }),
      ),
      a = document.createElement("a");
    a.href = href;
    a.download = `ABnexus-${r.method}-iterations.csv`;
    a.click();
    setTimeout(() => URL.revokeObjectURL(href), 1000);
  });
}
let practiceMode = "mcq";
function practice() {
  if (!supports(method, "iteration")) practiceMode = "mcq";
  render(
    heading(
      "Practice room",
      "Think it through. Check your steps. Improve your score.",
    ) +
      `<div class="tabs" role="group" aria-label="Practice type">${(supports(
        method,
        "iteration",
      )
        ? [
            ["mcq", "Concept questions"],
            ["bank", "Iteration exercises"],
            ["custom", "Your own problem"],
          ]
        : [["mcq", "Concept questions"]]
      )
        .map(
          ([k, l]) =>
            `<button class="tab ${practiceMode === k ? "active" : ""}" data-mode="${k}">${l}</button>`,
        )
        .join("")}</div><div id="practice-body"></div>`,
  );
  $$("[data-mode]").forEach((b) =>
    on(b, "click", () => {
      practiceMode = b.dataset.mode;
      practice();
    }),
  );
  const target = $("#practice-body");
  if (practiceMode === "mcq") {
    const qs = state.questions.filter((q) => q.method_id == method.method_id);
    target.innerHTML = `<section class="card"><div class="section-head"><h2>Check your understanding</h2><span class="badge">5 points per first correct answer</span></div>${qs.map((q, i) => `<form class="question" data-question="${q.question_id}"><p class="eyebrow">QUESTION ${i + 1} / ${qs.length}</p><h3>${richText(q.question)}</h3><div class="options">${["a", "b", "c", "d"].map((c) => `<label><input type="radio" name="answer" required value="${c.toUpperCase()}"><span>${c.toUpperCase()}. ${richText(q["option_" + c])}</span></label>`).join("")}</div><button class="btn">Check answer</button><div class="feedback" aria-live="polite"></div></form>`).join("")}</section>`;
    $$(".question").forEach((form) =>
      on(form, "submit", async (e) => {
        e.preventDefault();
        await busy(form, async () => {
          const r = await api("quiz", {
            question_id: form.dataset.question,
            answer: new FormData(form).get("answer"),
          });
          $(".feedback", form).innerHTML =
            `<div class="notice ${r.correct ? "" : "error"}">${r.correct ? "✓ Correct" : "✕ Not quite"}. Answer: ${esc(r.answer)}. ${richText(r.explanation)} ${r.points ? `+${r.points} points.` : "No additional points for this attempt."}</div>`;
        });
      }),
    );
  } else {
    const bank = state.iteration_problems.filter(
      (p) => p.method_id == method.method_id,
    );
    target.innerHTML = `<div class="solver-layout"><form id="iteration-start" class="card"><h3>${practiceMode === "bank" ? "Choose an exercise" : "Build your exercise"}</h3>${practiceMode === "bank" ? `<label>Problem<select name="problem_id">${bank.map((p) => `<option value="${p.problem_id}">${p.problem_type === "CUSTOM" ? "My problem · " : ""}${esc(p.title)}</option>`).join("")}</select></label><div id="iteration-description" class="small muted"></div>` : inputs({ ...defaults(), max_iterations: 5 }, 10)}<button class="btn primary wide">Start iteration table →</button><p class="form-note">Up to 20 points per bank problem. Custom exercises share a 20-point allowance per method. Only improvements earn more points.</p></form><section class="card" id="iteration-work"><div class="empty"><h2>Show your working.</h2><p>Fill the table yourself. Each numeric cell is checked with the displayed tolerance.</p></div></section></div>`;
    if (practiceMode === "bank") {
      if (!bank.length) {
        $("#iteration-start button").disabled = true;
        $("#iteration-description").textContent =
          "No exercises published yet. Use Your own problem to practise a custom equation.";
      }
      const update = () => {
        const p = bank.find(
          (p) => p.problem_id == $("#iteration-start select").value,
        );
        $("#iteration-description").innerHTML = p
          ? `<p>${richText(p.question)}</p><p>${problemLine(p.input_data)}</p>`
          : "No exercises published yet. Use Your own problem to practise a custom equation.";
      };
      update();
      on("#iteration-start select", "change", update);
    }
    on("#iteration-start", "submit", async (e) => {
      e.preventDefault();
      const form = e.currentTarget;
      await busy(form, async () => {
        const data =
          practiceMode === "bank"
            ? { problem_id: new FormData(form).get("problem_id") }
            : { method_id: method.method_id, input: formInput(form) };
        const r = await api("iteration_start", data);
        iterationTable(r);
      });
    });
  }
}
function iterationTable(r) {
  const target = $("#iteration-work"),
    mask = new Set(r.cells);
  target.innerHTML = `<h2>Calculate each value</h2><p class="small muted">${equationHTML(r.input.equation)} · ${esc(inputSummary(r.input))}</p><p class="small muted">Cell accepted when difference ≤ max(${r.abs_tolerance}, ${r.rel_tolerance} × |answer|). Use at least 6 decimal places. A blank cell is incorrect.</p><form id="iteration-grade"><div class="table-wrap"><table class="iteration-grid"><thead><tr><th>n</th>${r.columns.map((c) => `<th>${columnMath(c, r.method || r.input?.method, r.labels)}</th>`).join("")}</tr></thead><tbody>${Array.from({ length: r.row_count }, (_, i) => `<tr><td>${i + 1}</td>${r.columns.map((c) => `<td>${mask.has(`${i + 1}:${c}`) ? `<input name="${i + 1}:${c}" aria-label="Iteration ${i + 1}, ${esc(c)}" inputmode="decimal" autocomplete="off" maxlength="40">` : "—"}</td>`).join("")}</tr>`).join("")}</tbody></table></div><button class="btn primary" style="margin-top:18px">Check my table</button><div id="iteration-feedback" aria-live="polite"></div></form>`;
  on("#iteration-grade", "submit", async (e) => {
    e.preventDefault();
    const form = e.currentTarget;
    await busy(form, async () => {
      const result = await api("iteration_submit", {
        attempt_id: r.attempt_id,
        cells: Object.fromEntries(new FormData(form)),
      });
      for (const inp of $$("input", form)) {
        const fb = result.feedback[inp.name];
        if (!fb) continue;
        inp.readOnly = true;
        inp.closest("td").classList.add(fb.correct ? "correct" : "incorrect");
        inp.insertAdjacentHTML(
          "afterend",
          `<span class="cell-feedback">${fb.correct ? "✓ Correct" : `✕ Expected ${num(fb.expected)}`}</span>`,
        );
      }
      $("#iteration-feedback").innerHTML = message(
        `${result.correct}/${result.total} cells correct · ${result.score}% · +${points(result.points)} points. Start a new table to try again.`,
        result.score >= 80 ? "" : "warning",
      );
      $("button", form).remove();
    });
  });
}
function codeLab() {
  if (!supports(method, "code")) {
    render(
      heading(
        "Code lab",
        "Choose a method with an installed calculation engine.",
      ) +
        message(
          "This method has no coding exercise adapter. Its available learning and solving activities remain accessible.",
          "info",
        ),
    );
    return;
  }
  const problems = state.code_problems.filter(
    (p) => p.method_id == method.method_id,
  );
  render(
    heading(
      "Code lab",
      "Turn the algorithm into your own Python or C program.",
    ) +
      `<div class="code-layout"><form class="card" id="code-config"><h3>Exercise settings</h3><label>Problem<select id="code-problem">${problems.map((p) => `<option value="${p.code_problem_id}">${esc(p.title)}</option>`).join("")}<option value="custom">My own equation</option></select></label><label>Language<select id="code-language"><option>Python</option><option>C</option></select></label><div id="code-inputs"></div></form><div class="stack"><section class="card"><div class="section-head"><h2>Your program</h2><button id="load-sample" class="btn" type="button">Load example</button></div><p clas="small muted">Read the supplied values from stdin. Print your answer on the last non-empty output line; a label before the number (for example y(0.5) = 1.2345) is fine. <br>You may write, edit, and paste your code directly from your preferred code editor. </p><textarea id="code-editor" class="code-textarea" aria-label="Program source" spellcheck="false"></textarea><div class="row between" style="margin-top:16px"><span class="small muted">Python 3 / GCC C17 · 3 s per execution</span><button id="run-code" class="btn primary" type="button">Run & check →</button></div><div class="notice warning">Only the final output is checked. Verify your algorithm and procedure manually; a matching answer does not prove correct implementation.</div></section><section class="card" id="code-output"><h3>Output & feedback</h3><p class="muted small">Run your program to see output, errors and each test result. Submissions are saved to history.</p></section></div></div>`,
  );
  const textarea = $("#code-editor");
  editor = window.CodeMirror
    ? CodeMirror.fromTextArea(textarea, {
        lineNumbers: true,
        mode: "python",
        indentUnit: 4,
        tabSize: 4,
        lineWrapping: false,
      })
    : null;
  const source = () =>
    $("#code-problem").value === "custom"
      ? { method_id: method.method_id, input: formInput($("#code-config")) }
      : { code_problem_id: $("#code-problem").value };
  const current = () =>
    $("#code-problem").value === "custom"
      ? formInput($("#code-config"))
      : problems.find((p) => p.code_problem_id == $("#code-problem").value)
          .input_data;
  const change = () => {
    const custom = $("#code-problem").value === "custom",
      p = problems.find((p) => p.code_problem_id == $("#code-problem").value);
    $("#code-inputs").innerHTML = custom
      ? inputs(defaults())
      : `<p class="small muted">${richText(p.description)}</p>${p.input_data.equation !== undefined ? `<div class="notice info">${equationHTML(p.input_data.equation)}</div>` : ""}<p class="small muted">${esc(inputSummary(p.input_data))}</p>`;
    $("#code-inputs").insertAdjacentHTML(
      "beforeend",
      `<p class="form-note">stdin: ${esc(!custom && p?.stdin_template ? p.stdin_template.replace(/[{}]/g, "").replace(/\\n/g, " ↵ ") : method.engine?.stdin_help)}<br>${!custom && p?.stdin_template ? "Read the values in exactly this order. " : ""}Separate values with spaces. A newline is supplied.</p>`,
    );
    // The generated example uses the method's standard input order, so it does not fit a problem with its own order.
    const own = !custom && !!p?.stdin_template;
    $("#load-sample").disabled = own;
    $("#load-sample").title = own
      ? "This problem reads its input in its own order, so the generic example does not apply."
      : "";
  };
  change();
  on("#code-config", "submit", (e) => e.preventDefault());
  on("#code-problem", "change", change);
  on("#code-language", "change", () => {
    editor?.setOption(
      "mode",
      $("#code-language").value === "Python" ? "python" : "text/x-csrc",
    );
    toast(
      "Language changed. Load an example or enter a program in this language.",
    );
  });
  async function loadSample() {
    if (!$("#code-config").reportValidity()) return;
    const r = await api("code_sample", {
      method_id: method.method_id,
      input: current(),
      language: $("#code-language").value,
    });
    if (editor) editor.setValue(r.code);
    else textarea.value = r.code;
    toast("Example loaded. stdin: " + r.stdin.trim());
  }
  on("#load-sample", "click", async () => {
    const existing = editor ? editor.getValue() : textarea.value;
    if (
      existing.trim() &&
      !confirm("Replace the current editor contents with the example?")
    )
      return;
    await loadSample();
  });
  on("#run-code", "click", async (e) => {
    if (!$("#code-config").reportValidity()) return;
    const code = editor ? editor.getValue() : textarea.value;
    if (!code.trim()) {
      toast("Enter a program or load an example first.");
      return;
    }
    const b = e.currentTarget;
    b.disabled = true;
    b.textContent = "Running…";
    $("#code-output").innerHTML =
      '<h3>Running your program…</h3><p class="muted small">Testing each case in an isolated execution container.</p>';
    try {
      const r = await api("code_run", {
        ...source(),
        language: $("#code-language").value,
        code,
      });
      $("#code-output").innerHTML = codeFeedback(r);
      toast(
        r.correct
          ? `Output matched. +${points(r.points)} points.`
          : "Submission saved. Review the feedback.",
      );
    } catch (err) {
      $("#code-output").innerHTML = message(err.message, "error");
    } finally {
      b.disabled = false;
      b.textContent = "Run & check →";
    }
  });
  const stub = "# Write your program here, or choose Load example.\n";
  if (editor) editor.setValue(stub);
  else textarea.value = stub;
}
function codeFeedback(r) {
  return `<div class="section-head"><h3>Execution results</h3><span class="badge ${r.correct ? "" : "orange"}">${r.correct ? "Passed" : esc(r.status)}</span></div><p class="small muted">${points(r.time_ms || 0)} ms · ${r.correct ? "All final outputs match the tolerance." : "Review the code and output below."}</p>${(r.cases || []).map((c, i) => `<details open><summary>Case ${i + 1} · ${c.correct ? "✓ Output matched" : c.status === "COMPLETED" ? "✕ Output did not match" : esc(c.status)}</summary><p class="small muted">stdin: <code>${esc(c.stdin.trim().replace(/\n/g, " ↵ "))}</code><br>Reference answer: ${[].concat(c.expected).map(num).join("  ")}</p><pre class="output">${esc(c.stdout || "(no stdout)")}</pre>${c.stderr ? `<pre class="output">${esc(c.stderr)}</pre>` : ""}</details>`).join("")}`;
}
let historyKind = "solver",
  historyPage = 1;
async function historyPageView() {
  render(
    heading(
      "Your history",
      "Revisit inputs, working steps, feedback and source code.",
      false,
    ) +
      `<div class="tabs">${[
        ["solver", "Solver"],
        ["mcq", "MCQs"],
        ["iteration", "Iteration practice"],
        ["code", "Code submissions"],
      ]
        .map(
          ([k, v]) =>
            `<button class="tab ${historyKind === k ? "active" : ""}" data-history="${k}">${v}</button>`,
        )
        .join(
          "",
        )}</div><section class="card" id="history-list"><p class="loading">Loading history…</p></section>`,
  );
  $$("[data-history]").forEach((b) =>
    on(b, "click", async () => {
      historyKind = b.dataset.history;
      historyPage = 1;
      await historyPageView();
    }),
  );
  const r = await api("history", undefined, {
    kind: historyKind,
    page: historyPage,
  });
  $("#history-list").innerHTML = r.items.length
    ? `<div class="table-wrap"><table><thead><tr><th>Problem</th><th>Method</th><th>Result</th><th>Date</th><th></th></tr></thead><tbody>${r.items.map((x) => `<tr><td class="history-title">${esc(x.title)}</td><td>${esc(x.method)}</td><td><span class="badge">${esc(x.score !== undefined && x.score !== null ? x.score + "%" : historyKind === "code" && x.status === "COMPLETED" ? (x.is_correct == 1 ? "Passed" : "Mismatch") : x.status)}</span></td><td>${esc(date(x.date))}</td><td><button class="btn" data-detail="${x.id}">View</button></td></tr>`).join("")}</tbody></table></div><div class="pagination"><button class="btn" id="history-prev" ${r.page <= 1 ? "disabled" : ""}>← Previous</button><span class="small muted">${r.page} / ${r.pages}</span><button class="btn" id="history-next" ${r.page >= r.pages ? "disabled" : ""}>Next →</button></div>`
    : '<div class="empty"><h2>A fresh page.</h2><p>Your attempts will appear here after you start learning.</p></div>';
  on("#history-prev", "click", async () => {
    historyPage--;
    await historyPageView();
  });
  on("#history-next", "click", async () => {
    historyPage++;
    await historyPageView();
  });
  $$("[data-detail]").forEach((b) =>
    on(b, "click", async () => {
      const r = await api("detail", undefined, {
        kind: historyKind,
        id: b.dataset.detail,
      });
      const t = $("#detail-body"),
        x = r.entry;
      t.innerHTML = "";
      $("#detail-dialog").showModal();
      if (historyKind === "solver") showResult(x.result_data, t);
      if (historyKind === "mcq")
        t.innerHTML = `<h3>${richText(x.question)}</h3>${["a", "b", "c", "d"].map((c) => `<p>${c.toUpperCase()}. ${richText(x["option_" + c])}</p>`).join("")}<div class="notice ${x.is_correct == 1 ? "" : "error"}">Your answer: ${esc(x.selected_answer)}. Correct answer: ${esc(x.correct_answer)}. ${richText(x.explanation)}</div>`;
      if (historyKind === "iteration")
        t.innerHTML = `<h3>${esc(x.title)}</h3><p>Score: ${x.score ?? "Not graded"}${x.score !== null ? "%" : ""}</p><p class="small muted">${esc(x.input_data.equation)} = 0 · ${esc(inputSummary(x.input_data))}</p>${x.cells.length ? `<div class="table-wrap"><table><thead><tr><th>Iteration</th><th>Column</th><th>Your value</th><th>Expected</th><th>Result</th></tr></thead><tbody>${x.cells.map((c) => `<tr><td>${c.iteration_no}</td><td>${esc(c.column_name)}</td><td>${num(c.student_value)}</td><td>${num(c.correct_value)}</td><td>${c.is_correct == 1 ? "✓ Correct" : "✕ Incorrect"}</td></tr>`).join("")}</tbody></table></div>` : message("This attempt was not submitted. Start a new table from Practice.", "info")}`;
      if (historyKind === "code")
        t.innerHTML = `<h3>${esc(x.language)} · ${esc(x.input_data.equation)}</h3>${codeFeedback({ status: x.execution_status, correct: x.is_correct == 1, cases: x.output_data || [], time_ms: x.execution_time_ms })}<details><summary>Saved source code</summary><pre>${esc(x.code)}</pre></details>`;
    }),
  );
}
function date(v) {
  const d = new Date(v.replace(" ", "T") + "Z");
  return Number.isNaN(d.valueOf())
    ? v
    : d.toLocaleString(undefined, { dateStyle: "medium", timeStyle: "short" });
}
async function leaderboard() {
  render(
    heading(
      "Leaderboard",
      "Celebrate progress across every kind of practice.",
      false,
    ) +
      `<section class="card" id="leaderboard"><p class="loading">Loading scores…</p></section>`,
  );
  const r = await api("leaderboard");
  let previous = null,
    rank = 0;
  $("#leaderboard").innerHTML =
    `<div class="section-head"><h2>The learning community</h2><span class="badge">${state.user.role === "ADMIN" ? "Admin preview · not ranked" : `Your rank: #${r.you.rank} · ${points(r.you.total)} points`}</span></div><p class="small muted">Top 100 learners. Equal totals share a rank. Repeating an already-correct answer does not add points.</p><div class="table-wrap"><table><thead><tr><th>Rank</th><th>Learner</th><th>Solver</th><th>MCQs</th><th>Iteration</th><th>Code</th><th>Total points</th></tr></thead><tbody>${r.entries
      .map((x, i) => {
        if (Number(x.total) !== previous) rank = i + 1;
        previous = Number(x.total);
        return `<tr class="${x.user_id == state.user.user_id ? "own-row" : ""}"><td class="rank">${rank}</td><td>${esc(x.name)} ${x.user_id == state.user.user_id ? '<span class="badge">You</span>' : ""}</td><td>${points(x.solver)}</td><td>${points(x.mcq)}</td><td>${points(x.iteration)}</td><td>${points(x.code)}</td><td><strong>${points(x.total)}</strong></td></tr>`;
      })
      .join("")}</tbody></table></div>`;
}
function account() {
  const own = state.iteration_problems.filter(
    (p) => p.created_by == state.user.user_id,
  );
  render(
    heading(
      "Your account",
      "Manage your profile and custom practice problems.",
      false,
    ) +
      `<div class="grid2"><form id="profile-form" class="card"><h2>Profile</h2><label>Display name<input name="name" required maxlength="100" value="${esc(state.user.name)}"></label><label>Email address<input readonly value="${esc(state.user.email)}"></label><p class="small muted">Email identifies your account. Your display name is visible on the leaderboard.</p><button class="btn primary">Save profile</button></form><section class="card"><h2>Scoring rules</h2><p class="small muted">Solver: 2 points for a first successful run per method. MCQs: 5 points per question’s first correct answer. Iterations: up to 20 points per bank problem, awarded as your best score improves. Custom tables share 20 points per method. Code: 10 points per passed bank problem; custom code shares 10 points per method.</p><p class="small muted">These limits keep retries useful without giving extra points for the same achievement.</p><form method="post" action="${base}/logout.php"><input type="hidden" name="csrf" value="${esc(token)}"><button class="signout">Sign out ↗</button></form></section></div><section class="card" style="margin-top:20px"><h2>Your custom practice problems</h2><p class="small muted">Removing a problem hides it from the practice list. Your attempts and points stay in history.</p>${own.length ? own.map((p) => `<div class="row between" style="padding:12px 0;border-bottom:1px solid var(--line)"><span>${esc(p.title)}</span><button class="btn danger" data-hide="${p.problem_id}">Remove</button></div>`).join("") : '<p class="muted">Create your first problem in Practice → Your own problem.</p>'}</section>`,
  );
  on("#profile-form", "submit", async (e) => {
    e.preventDefault();
    await busy(e.currentTarget, async () => {
      await api("profile", { name: new FormData(e.currentTarget).get("name") });
      await refresh();
      account();
      $(".profile-chip>span:last-child").textContent = state.user.name;
      toast("Profile updated.");
    });
  });
  $$("[data-hide]").forEach((b) =>
    on(b, "click", async () => {
      await api("hide_problem", { problem_id: b.dataset.hide });
      await refresh();
      account();
      toast("Problem removed from your list.");
    }),
  );
}
async function renderPage() {
  if (
    !method &&
    !["dashboard", "methods", "history", "leaderboard", "account"].includes(
      page,
    )
  ) {
    render(
      heading(
        "No published methods",
        "Your administrator can publish a method from Admin studio.",
        false,
      ),
    );
    return;
  }
  const fn =
    {
      dashboard,
      methods: methodsPage,
      learn,
      solver,
      practice,
      code: codeLab,
      history: historyPageView,
      leaderboard,
      account,
    }[page] || dashboard;
  try {
    await fn();
  } catch (err) {
    render(
      heading("Something needs attention", err.message, false) +
        `<button id="retry" class="btn primary">Try again</button>`,
    );
    on("#retry", "click", () => location.reload());
  }
}
on("#decimal-places", "change", async (e) => {
  const control = e.currentTarget,
    old = decimals;
  control.disabled = true;
  try {
    const r = await api("preferences", {
      decimal_places: Number(control.value),
    });
    decimals = r.decimal_places;
    state.user.decimal_places = decimals;
    $$("[data-number]").forEach((n) => (n.textContent = fmt(n.dataset.number)));
    $$(".precision-count").forEach((n) => (n.textContent = decimals));
    precisionRepaint();
    refreshRoundingNotes();
    refreshBlockViews();
    toast("Display precision saved. Calculation accuracy is unchanged.");
  } catch (err) {
    control.value = old;
    throw err;
  } finally {
    control.disabled = false;
  }
});
on("#close-dialog", "click", () => $("#detail-dialog").close());
try {
  state = await api("bootstrap");
  decimals = Number(state.user.decimal_places ?? 6);
  $("#decimal-places").value = decimals;
  if (
    !state.methods.length &&
    !["dashboard", "methods", "history", "leaderboard", "account"].includes(
      page,
    )
  ) {
    render(
      heading(
        "No published methods",
        "Your administrator can publish a method from Admin studio.",
        false,
      ),
    );
  }
  method =
    state.methods.find(
      (m) => m.method_id == new URLSearchParams(location.search).get("method"),
    ) || state.methods[0];
  await renderPage();
  if (matchMedia("(max-width: 900px)").matches) {
    const nav = $(".sidebar nav"),
      active = $(".nav-link.active");
    nav.scrollLeft =
      active.offsetLeft -
      nav.offsetLeft -
      (nav.clientWidth - active.clientWidth) / 2;
  }
} catch (err) {
  $("#app").innerHTML = message(err.message, "error");
  $("#app").setAttribute("aria-busy", "false");
}
