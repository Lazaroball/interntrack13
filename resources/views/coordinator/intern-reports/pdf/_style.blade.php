{{-- Shared style for the InternTrack Reports PDFs (dompdf: tables and inline CSS only) --}}
<style>
    @page { margin: 28px 32px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1e293b; }
    h1 { font-size: 13px; margin: 0 0 3px; text-align: center; }
    h2 { font-size: 10px; margin: 14px 0 5px; padding-bottom: 3px; border-bottom: 1.5px solid #2563eb; color: #1e3a8a; text-transform: uppercase; letter-spacing: .4px; }
    .center { text-align: center; }
    .muted { color: #64748b; }
    .meta { text-align: center; margin: 0 0 10px; color: #475569; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #f1f5f9; text-align: left; font-size: 8px; text-transform: uppercase; color: #475569; padding: 4px 5px; border: 1px solid #cbd5e1; }
    td { padding: 4px 5px; border: 1px solid #cbd5e1; vertical-align: top; }
    td.n, th.n { text-align: center; }
    tr.total td { background: #f8fafc; font-weight: bold; }
    .ok { color: #047857; font-weight: bold; }
    .warn { color: #b45309; font-weight: bold; }
    .bad { color: #be123c; font-weight: bold; }
    .hte { margin-top: 12px; }
    .hte-head { background: #eff6ff; border: 1px solid #bfdbfe; padding: 5px 7px; margin-bottom: 0; }
    .sign { margin-top: 26px; }
    .sign td { border: none; width: 50%; padding-top: 22px; }
    .line { border-top: 1px solid #334155; width: 70%; padding-top: 2px; }
    .foot { margin-top: 12px; font-size: 7.5px; color: #94a3b8; }
    .empty { text-align: center; padding: 18px; color: #64748b; border: 1px dashed #cbd5e1; }
    tr { page-break-inside: avoid; }
</style>
