<style>
/* Tahap 12F: tambahan scoped; tidak mengganti token global Glass UI. */
.fi{--fi-line:rgba(230,250,237,.23);--fi-text:#f1fbf4;--fi-muted:#c6ded0;--fi-panel:rgba(15,45,33,.57);--fi-hover:rgba(39,112,75,.72);color:var(--fi-text)}
.fi :is(.ui-caption,.fi-muted){color:var(--fi-muted)!important}
.fi-panel{background:var(--fi-panel);border:1px solid var(--fi-line);border-radius:16px;padding:1.1rem;backdrop-filter:blur(8px)}
.fi-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:1rem}.fi-main-grid{display:grid;grid-template-columns:minmax(0,2fr) minmax(260px,1fr);gap:1rem}
.fi-metric{font-size:1.75rem;font-weight:700;line-height:1.2;margin:.3rem 0}.fi-label{font-size:.8rem;color:var(--fi-muted);letter-spacing:.045em;text-transform:uppercase}
.fi-heading{font-weight:700;font-size:1.15rem}.fi-list{display:grid;gap:.65rem}.fi-item{border-bottom:1px solid var(--fi-line);padding:.75rem 0}.fi-item:last-child{border:0}.fi-actions{display:flex;flex-wrap:wrap;gap:.55rem;align-items:center}
.fi-link,.fi-btn{display:inline-flex;align-items:center;gap:.4rem;color:var(--fi-text);border:1px solid var(--fi-line);padding:.55rem .85rem;border-radius:10px;text-decoration:none;font-size:.875rem;font-weight:650;background:rgba(19,55,39,.52);cursor:pointer}
.fi-link:hover,.fi-btn:hover{background:var(--fi-hover)}.fi-btn-primary{background:#236948;color:#fff;border-color:#72ad86}.fi-btn-primary:hover{background:#1a5036}
.fi-muted{font-size:.875rem}.fi-table-scroll{overflow-x:auto;max-width:100%}.fi-table{width:100%;min-width:790px;border-collapse:collapse;text-align:left;font-size:.9rem}.fi-table th{color:#d3e9db;text-transform:uppercase;letter-spacing:.045em;font-size:.72rem}.fi-table th,.fi-table td{padding:.9rem .65rem;border-bottom:1px solid var(--fi-line);vertical-align:top}.fi-table td strong{color:var(--fi-text)}
.fi-tag{display:inline-flex;border-radius:9px;border:1px solid var(--fi-line);padding:.25rem .5rem;font-size:.75rem;font-weight:700;background:rgba(16,63,43,.65)}.fi-tag-warn{border-color:#caac66;color:#ffdf9c}.fi-tag-success{border-color:#80b995;color:#d5f7e0}
.fi-field{display:grid;gap:.4rem;font-size:.85rem;font-weight:650}.fi-input{width:100%;min-width:0;background:#fcfdfa;color:#1c3427;border:1px solid #b4c9bb;border-radius:10px;padding:.7rem .8rem;font:inherit}.fi-input:focus{outline:3px solid #96d8b1;outline-offset:2px}.fi-form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.9rem}.fi-details>summary{cursor:pointer;list-style:none;width:max-content}.fi-details>summary::-webkit-details-marker{display:none}.fi-details[open] .fi-detail-body{margin-top:1rem}
.fi :is(a,button,summary,input,select,textarea):focus-visible{outline:3px solid #e2c778;outline-offset:3px}.fi-empty{padding:1.5rem;background:rgba(18,45,32,.5);border:1px dashed var(--fi-line);border-radius:12px;color:var(--fi-muted)}
.fi-alert{border:1px solid #f1b2a5;color:#ffe7e1;background:rgba(117,27,22,.45);border-radius:10px;padding:.85rem}
/* Modul Penghuni & Sewa: pesan galat per field, daftar detail, dan tab. */
.fi-error{color:#ffd2c8;font-size:.8rem;font-weight:600}.fi-input[aria-invalid=true]{border-color:#e07b66;outline:2px solid rgba(224,123,102,.45)}
.fi-dl{display:grid;grid-template-columns:minmax(140px,220px) minmax(0,1fr);gap:.55rem 1rem;margin:0}.fi-dl dt{color:var(--fi-muted);font-size:.85rem}.fi-dl dd{margin:0;font-weight:600}
.fi-tabs{display:flex;gap:.4rem;flex-wrap:wrap}.fi-tab-active{background:#236948;color:#fff;border-color:#72ad86}.fi-btn-danger{border-color:#e09a8a;color:#ffe2dc;background:rgba(117,27,22,.55)}.fi-btn-danger:hover{background:rgba(150,35,28,.75)}
@media(max-width:560px){.fi-dl{grid-template-columns:1fr}}
@media(max-width:1100px){.fi-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.fi-main-grid{grid-template-columns:1fr}}@media(max-width:560px){.fi-grid,.fi-form-grid{grid-template-columns:1fr}.fi-panel{padding:.9rem}.fi-metric{font-size:1.45rem}}
@media(prefers-reduced-motion:reduce){.fi *{scroll-behavior:auto!important;transition:none!important;animation:none!important}}
</style>
