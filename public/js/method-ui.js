import { escapeHTML as esc, tex, richText } from "./math-ui.js";
import { methodModules } from "./methods/registry.js";

export const isBlockMethod = (m) => m?.engine?.presentation === "blocks";
export const supports = (m, capability) =>
  m?.engine?.capabilities?.[capability] === true;
export function validateClient(key, input) {
  return methodModules[key]?.solve?.(input);
}
export function dynamicInputs(definition, input = {}, prefix = "") {
  const values = { ...definition.defaults, ...input };
  return `<div class="engine-fields">${definition.fields
    .map((f) => {
      const name = prefix + f.key,
        value = values[f.key] ?? "",
        required = f.required ? "required" : "",
        hint = f.help ? `<span class="field-help">${esc(f.help)}</span>` : "";
      if (f.type === "json" || f.type === "textarea")
        return `<label>${esc(f.label)}<textarea name="${esc(name)}" rows="4" ${required}>${esc(f.type === "json" && typeof value !== "string" ? JSON.stringify(value) : value)}</textarea>${hint}</label>`;
      if (f.type === "select")
        return `<label>${esc(f.label)}<select name="${esc(name)}">${f.options.map((o) => `<option value="${esc(o.value)}" ${String(o.value) === String(value) ? "selected" : ""}>${esc(o.label)}</option>`).join("")}</select>${hint}</label>`;
      return `<label>${esc(f.label)}<input name="${esc(name)}" type="${f.type === "number" ? "number" : "text"}" value="${esc(value)}" ${required} ${f.type === "number" ? `step="${esc(f.step ?? "any")}" ${f.min !== undefined ? `min="${esc(f.min)}"` : ""} ${f.max !== undefined ? `max="${esc(f.max)}"` : ""}` : 'maxlength="10000"'}>${hint}</label>`;
    })
    .join("")}</div>`;
}
export function readDynamic(form, definition, prefix = "") {
  const data = new FormData(form),
    q = {};
  for (const f of definition.fields) {
    const raw = data.get(prefix + f.key);
    if (raw === null || raw === "") {
      if (f.required) throw Error("Complete " + f.label + ".");
      continue;
    }
    try {
      q[f.key] =
        f.type === "number"
          ? Number(raw)
          : f.type === "json"
            ? JSON.parse(raw)
            : raw;
    } catch {
      throw Error("Use valid JSON for " + f.label + ".");
    }
  }
  return q;
}
const matrixHTML = (values, label, number) =>
  `<div class="matrix-scroll"><div class="result-matrix" role="table" aria-label="${esc(label)}">${values.map((row) => `<div class="matrix-row" role="row">${row.map((v) => `<span role="cell">${typeof v === "number" ? number(v) : esc(v)}</span>`).join("")}</div>`).join("")}</div></div>`;
export function blocksHTML(result, { number, format }) {
  return (result.blocks || [])
    .map((b, i) => {
      let content = "";
      if (b.type === "text")
        content = `<div class="lesson-text">${richText(b.text)}</div>`;
      else if (b.type === "math")
        content = `<div class="textbook">${tex(b.tex, true)}</div>`;
      else if (b.type === "metrics")
        content = `<div class="block-metrics">${b.items.map((v) => `<div><span>${esc(v.label)}</span><strong>${typeof v.value === "number" ? number(v.value) : esc(v.value)}</strong></div>`).join("")}</div>`;
      else if (b.type === "matrix")
        content = matrixHTML(b.values, b.title || "Matrix", number);
      else if (b.type === "matrices")
        content = `<div class="matrix-sequence">${b.items.map((m) => `<figure><figcaption><strong>${esc(m.title)}</strong>${m.note ? `<span>${esc(m.note)}</span>` : ""}</figcaption>${matrixHTML(m.values, m.title, number)}</figure>`).join("")}</div>`;
      else if (b.type === "steps")
        content = `<ol class="algorithm-cards">${b.items.map((s, n) => `<li><span class="step-index">${n + 1}</span><div><h3>${esc(s.title)}</h3><div class="lesson-text">${richText(s.text)}</div>${s.math ? `<div class="step-formula">${tex(s.math, true)}</div>` : ""}</div></li>`).join("")}</ol>`;
      else if (b.type === "table")
        content = `<div class="table-wrap"><table><thead><tr>${b.columns.map((c) => `<th>${esc(c)}</th>`).join("")}</tr></thead><tbody>${b.rows.map((row) => `<tr>${row.map((v) => `<td>${typeof v === "number" ? number(v) : esc(v)}</td>`).join("")}</tr>`).join("")}</tbody></table></div>`;
      else if (b.type === "graph")
        content = `<div class="chart block-chart" data-block-graph="${i}" role="img" aria-label="${esc(b.title || "Method graph")}"></div>`;
      else
        content =
          '<p class="muted">This result block needs an updated display component.</p>';
      return `<section class="card result-block"><h3>${esc(b.title || "Working")}</h3>${content}</section>`;
    })
    .join("");
}
export function drawBlockGraphs(result, target, decimalPlaces = 6) {
  target.querySelectorAll("[data-block-graph]").forEach((el) => {
    const b = result.blocks[Number(el.dataset.blockGraph)],
      plot = b.plot ?? methodModules[result.method]?.graph?.(result, b.key);
    if (!plot || !window.Plotly) {
      el.textContent = "A graph renderer is not installed for this result.";
      return;
    }
    const data = plot.data.map((t) => ({
      ...t,
      hovertemplate: `x: %{x:.${decimalPlaces}f}<br>y: %{y:.${decimalPlaces}f}<extra>%{fullData.name}</extra>`,
    }));
    Plotly.react(
      el,
      data,
      {
        margin: { l: 55, r: 20, t: 30, b: 45 },
        paper_bgcolor: "transparent",
        plot_bgcolor: "transparent",
        font: { family: "system-ui", size: 12, color: "#52657c" },
        legend: { orientation: "h" },
        ...plot.layout,
      },
      { responsive: true, displaylogo: false },
    );
  });
}
