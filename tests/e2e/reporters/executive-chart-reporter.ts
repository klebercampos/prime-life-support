import fs from 'node:fs';
import path from 'node:path';
import type { FullResult, Reporter, TestCase, TestResult } from '@playwright/test/reporter';

type Row = {
  title: string;
  file: string;
  project: string;
  module: string;
  technique: string;
  status: string;
  durationMs: number;
  error: string;
  links: { label: string; href: string }[];
};

const MODULES = [
  'Portal',
  'QR/Equipamentos',
  'Tickets',
  'RMA',
  'Usuários/RBAC',
  'Notificações',
];

const TECHNIQUES = [
  'Transição de Estado',
  'Valor Limite',
  'RBAC/Segurança',
  'E2E',
  'Acessibilidade',
];

const COLORS = ['#1f4e79', '#2f6f4e', '#8a5a00', '#6b3fa0', '#0f6e6e', '#8c3a3a', '#5c6570'];

class ExecutiveChartReporter implements Reporter {
  private readonly rows = new Map<string, Row>();

  onTestEnd(test: TestCase, result: TestResult): void {
    const moduleName = annotation(test, 'Módulo') || 'Outros';
    const technique = annotation(test, 'Técnica de Teste') || 'Não classificado';
    const failed = result.status === 'failed' || result.status === 'timedOut' || result.status === 'interrupted';
    const reportDir = path.resolve('reports');
    const links = result.attachments
      .filter((item) => item.path && (failed || result.status !== 'passed'))
      .filter((item) => item.path)
      .map((item) => ({
        label: item.name || 'anexo',
        href: relativeHref(reportDir, item.path as string),
      }));

    this.rows.set(test.id, {
      title: test.title,
      file: path.basename(test.location.file),
      project: test.parent.project()?.name ?? '',
      module: moduleName,
      technique,
      status: result.status,
      durationMs: result.duration,
      error: failed ? (result.error?.message ?? '').split('\n')[0] : '',
      links: failed ? links : [],
    });
  }

  onEnd(result: FullResult): void {
    const rows = [...this.rows.values()].sort((a, b) => a.file.localeCompare(b.file) || a.title.localeCompare(b.title));
    const passed = rows.filter((row) => row.status === 'passed').length;
    const failed = rows.filter((row) => row.status === 'failed' || row.status === 'timedOut' || row.status === 'interrupted').length;
    const skipped = rows.length - passed - failed;
    const executed = passed + failed;
    const rate = executed === 0 ? 0 : Math.round((passed / executed) * 1000) / 10;
    const html = render({
      rows,
      passed,
      failed,
      skipped,
      total: rows.length,
      rate,
      durationMs: result.duration,
      outcome: result.status,
    });
    const dir = path.resolve('reports');
    fs.mkdirSync(dir, { recursive: true });
    fs.writeFileSync(path.join(dir, 'qa-report.html'), html, 'utf8');
  }
}

function annotation(test: TestCase, type: string): string {
  return test.annotations.find((item) => item.type === type)?.description ?? '';
}

function relativeHref(fromDir: string, file: string): string {
  const rel = path.relative(fromDir, file).split(path.sep).join('/');
  return rel.split('/').map((part) => encodeURIComponent(part)).join('/');
}

function countBy(rows: Row[], key: 'module' | 'technique', labels: string[]): { label: string; total: number; passed: number; failed: number }[] {
  const known = new Set(labels);
  const extras = [...new Set(rows.map((row) => row[key]).filter((label) => !known.has(label)))];
  return [...labels, ...extras].map((label) => {
    const group = rows.filter((row) => row[key] === label);
    return {
      label,
      total: group.length,
      passed: group.filter((row) => row.status === 'passed').length,
      failed: group.filter((row) => row.status === 'failed' || row.status === 'timedOut' || row.status === 'interrupted').length,
    };
  });
}

function esc(value: string): string {
  return value
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function formatDuration(ms: number): string {
  const seconds = Math.round(ms / 100) / 10;
  if (seconds < 60) {
    return `${seconds.toFixed(1)} s`;
  }
  const minutes = Math.floor(seconds / 60);
  const rest = Math.round(seconds % 60);
  return `${minutes} min ${rest} s`;
}

function donut(passed: number, failed: number, skipped: number): string {
  const total = Math.max(1, passed + failed + skipped);
  const radius = 70;
  const circ = 2 * Math.PI * radius;
  const parts = [
    { value: passed, color: '#1f7a4d' },
    { value: failed, color: '#b42318' },
    { value: skipped, color: '#98a2b3' },
  ];
  let offset = 0;
  const arcs = parts.map((part) => {
    const length = (part.value / total) * circ;
    const dash = `${length} ${circ - length}`;
    const circle = `<circle cx="90" cy="90" r="${radius}" fill="none" stroke="${part.color}" stroke-width="22" stroke-dasharray="${dash}" stroke-dashoffset="${-offset}" transform="rotate(-90 90 90)"></circle>`;
    offset += length;
    return part.value > 0 ? circle : '';
  }).join('');
  return `<svg viewBox="0 0 180 180" role="img" aria-label="Aprovados, falhos e pulados">
    <circle cx="90" cy="90" r="${radius}" fill="none" stroke="#e6e8ec" stroke-width="22"></circle>
    ${arcs}
    <text x="90" y="86" text-anchor="middle" font-size="22" font-weight="700" fill="#1c2430">${passed}</text>
    <text x="90" y="106" text-anchor="middle" font-size="11" fill="#5c6570">aprovados</text>
  </svg>`;
}

function bars(items: { label: string; total: number; passed: number; failed: number }[]): string {
  const max = Math.max(1, ...items.map((item) => item.total));
  const width = 640;
  const rowH = 36;
  const height = items.length * rowH + 8;
  const body = items.map((item, index) => {
    const y = index * rowH + 8;
    const barW = Math.round(((width - 230) * item.total) / max);
    const color = COLORS[index % COLORS.length];
    return `<text x="0" y="${y + 16}" font-size="12" fill="#1c2430">${esc(item.label)}</text>
      <rect x="210" y="${y}" width="${barW}" height="20" rx="4" fill="${color}"></rect>
      <text x="${218 + barW}" y="${y + 14}" font-size="12" fill="#1c2430">${item.passed}/${item.total}</text>`;
  }).join('');
  return `<svg viewBox="0 0 ${width} ${height}" role="img" aria-label="Barras de resultado">${body}</svg>`;
}

function render(data: {
  rows: Row[];
  passed: number;
  failed: number;
  skipped: number;
  total: number;
  rate: number;
  durationMs: number;
  outcome: string;
}): string {
  const modules = countBy(data.rows, 'module', MODULES);
  const techniques = countBy(data.rows, 'technique', TECHNIQUES);
  const moduleOptions = [...new Set(data.rows.map((row) => row.module))].sort();
  const generated = new Date().toISOString();
  const table = data.rows.map((row) => {
    const links = row.links.map((link) => `<a href="${esc(link.href)}">${esc(link.label)}</a>`).join(' · ');
    return `<tr data-status="${esc(row.status)}" data-module="${esc(row.module)}" data-technique="${esc(row.technique)}">
      <td>${esc(row.file)}</td>
      <td>${esc(row.title)}</td>
      <td>${esc(row.project)}</td>
      <td>${esc(row.module)}</td>
      <td>${esc(row.technique)}</td>
      <td><span class="pill pill-${esc(row.status)}">${esc(row.status)}</span></td>
      <td>${formatDuration(row.durationMs)}</td>
      <td>${links || esc(row.error)}</td>
    </tr>`;
  }).join('');

  return `<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Relatório executivo de QA — Prime Life Support Desk</title>
  <style>
    :root { color-scheme: light; }
    body { margin: 0; font-family: "Segoe UI", sans-serif; background: #f4f6f8; color: #1c2430; }
    main { max-width: 1180px; margin: 0 auto; padding: 32px 20px 64px; }
    h1 { margin: 0 0 4px; font-size: 28px; }
    h2 { margin: 32px 0 12px; font-size: 18px; }
    .lead { margin: 0; color: #5c6570; }
    .cards { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 12px; margin-top: 24px; }
    .card, .panel { background: #fff; border: 1px solid #e1e5ea; border-radius: 12px; padding: 16px; }
    .card span { display: block; color: #5c6570; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; }
    .card strong { display: block; margin-top: 6px; font-size: 28px; }
    .charts { display: grid; grid-template-columns: 280px 1fr; gap: 12px; }
    .charts-wide { display: grid; grid-template-columns: 1fr; gap: 12px; }
    svg { width: 100%; height: auto; }
    .legend { display: flex; flex-wrap: wrap; gap: 8px 16px; font-size: 13px; color: #5c6570; }
    .legend span { white-space: nowrap; }
    .swatch { display: inline-block; width: 10px; height: 10px; border-radius: 50%; margin-right: 6px; }
    table { width: 100%; border-collapse: collapse; background: #fff; }
    th, td { padding: 10px 12px; border-bottom: 1px solid #e1e5ea; text-align: left; vertical-align: top; font-size: 13px; }
    th { background: #f8fafb; }
    .filters { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
    input, select { font: inherit; padding: 8px 10px; border: 1px solid #cfd6dd; border-radius: 8px; background: #fff; }
    .pill { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; }
    .pill-passed { background: #e5f6ec; color: #1f7a4d; }
    .pill-failed, .pill-timedOut, .pill-interrupted { background: #fde8e6; color: #b42318; }
    .pill-skipped { background: #eef1f4; color: #5c6570; }
    a { color: #1f4e79; }
    @media (max-width: 900px) {
      .cards, .charts { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>
<main>
  <p class="lead">Prime Life Support Desk</p>
  <h1>Relatório executivo de QA</h1>
  <p class="lead">Gerado em ${esc(generated)} · suíte ${esc(data.outcome)} · taxa sobre testes executados (aprovados / (aprovados + falhos))</p>
  <section class="cards">
    <article class="card"><span>Total de testes</span><strong>${data.total}</strong></article>
    <article class="card"><span>Aprovados</span><strong>${data.passed}</strong></article>
    <article class="card"><span>Falhos</span><strong>${data.failed}</strong></article>
    <article class="card"><span>Pulados (Skipped)</span><strong>${data.skipped}</strong></article>
    <article class="card"><span>Taxa de sucesso</span><strong>${data.rate}%</strong></article>
    <article class="card"><span>Duração total</span><strong>${formatDuration(data.durationMs)}</strong></article>
  </section>
  <h2>Aprovados, falhos e pulados</h2>
  <section class="charts">
    <div class="panel">${donut(data.passed, data.failed, data.skipped)}
      <p class="legend"><span><i class="swatch" style="background:#1f7a4d"></i>Aprovados ${data.passed}</span><span><i class="swatch" style="background:#b42318"></i>Falhos ${data.failed}</span><span><i class="swatch" style="background:#98a2b3"></i>Pulados (Skipped) ${data.skipped}</span></p>
    </div>
    <div class="panel"><h2 style="margin-top:0">Por técnica de teste</h2>${bars(techniques)}</div>
  </section>
  <h2>Por módulo</h2>
  <section class="charts-wide"><div class="panel">${bars(modules)}</div></section>
  <h2>Casos</h2>
  <div class="filters">
    <label>Status <select id="filter-status"><option value="">Todos</option><option value="passed">Aprovados</option><option value="failed">Falhos</option><option value="timedOut">Tempo esgotado</option><option value="skipped">Pulados (Skipped)</option></select></label>
    <label>Módulo <select id="filter-module"><option value="">Todos</option>${moduleOptions.map((item) => `<option value="${esc(item)}">${esc(item)}</option>`).join('')}</select></label>
    <label>Busca <input id="filter-q" type="search" placeholder="Título ou arquivo"></label>
  </div>
  <div class="panel" style="padding:0; overflow:auto">
    <table>
      <thead><tr><th>Arquivo</th><th>Caso</th><th>Projeto</th><th>Módulo</th><th>Técnica</th><th>Status</th><th>Duração</th><th>Evidência</th></tr></thead>
      <tbody id="cases">${table}</tbody>
    </table>
  </div>
</main>
<script>
  const status = document.getElementById('filter-status');
  const moduleFilter = document.getElementById('filter-module');
  const query = document.getElementById('filter-q');
  function applyFilters() {
    const q = query.value.trim().toLowerCase();
    document.querySelectorAll('#cases tr').forEach(function (row) {
      const statusOk = !status.value || row.dataset.status === status.value || (status.value === 'failed' && (row.dataset.status === 'failed' || row.dataset.status === 'timedOut' || row.dataset.status === 'interrupted'));
      const moduleOk = !moduleFilter.value || row.dataset.module === moduleFilter.value;
      const text = row.textContent.toLowerCase();
      row.hidden = !(statusOk && moduleOk && (!q || text.indexOf(q) !== -1));
    });
  }
  status.addEventListener('change', applyFilters);
  moduleFilter.addEventListener('change', applyFilters);
  query.addEventListener('input', applyFilters);
</script>
</body>
</html>`;
}

export default ExecutiveChartReporter;
