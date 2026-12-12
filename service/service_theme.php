<?php
/**
 * Dizoora ERP - Shared Service Module Theme (compact, professional)
 * Include once per page, right AFTER includes/header.php:
 *   include __DIR__ . '/../includes/service_theme.php';
 * Uses the existing theme variables (navy surface, gold accent, success/danger).
 */
?>
<style>
/* ===== Dizoora Service Theme: tokens (fallbacks keep it safe if a var is missing) ===== */
:root {
    --svc-navy-900: #0B1220;
    --svc-navy-800: #0F172A;
    --svc-navy-700: #162033;
    --svc-line: var(--border-color, #263247);
    --svc-gold: var(--gold-light, #E8C766);
    --svc-gold-deep: #B8923A;
    --svc-text: var(--text-primary, #E5E9F0);
    --svc-muted: var(--text-muted, #8A97AD);
}

/* ===== Page header: compact with gold accent bar ===== */
.page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin: 0 0 12px 0 !important;
    padding: 10px 14px !important;
    background: linear-gradient(90deg, var(--svc-navy-700) 0%, var(--svc-navy-800) 100%);
    border: 1px solid var(--svc-line);
    border-left: 4px solid var(--svc-gold);
    border-radius: 8px;
}
.page-title {
    margin: 0 !important;
    font-size: 1.25rem !important;
    font-weight: 800 !important;
    line-height: 1.2;
    letter-spacing: .2px;
    background: linear-gradient(90deg, #F6E3A1, var(--svc-gold));
    -webkit-background-clip: text;
    background-clip: text;
    -webkit-text-fill-color: transparent;
    color: var(--svc-gold);
}
.page-subtitle {
    margin: 2px 0 0 0 !important;
    font-size: .8rem !important;
    color: var(--svc-muted) !important;
}

/* ===== Cards: tighter ===== */
.card {
    border: 1px solid var(--svc-line);
    border-radius: 8px;
    box-shadow: 0 2px 8px rgba(0,0,0,.25);
}
.card[style*="padding: 0"] { overflow: hidden; }

/* ===== Tables: gold-accented header, compact rows ===== */
.data-table { width: 100%; border-collapse: separate; border-spacing: 0; }
.data-table thead th {
    background: linear-gradient(180deg, #1B2740 0%, #131C30 100%) !important;
    color: var(--svc-gold) !important;
    font-size: .72rem !important;
    font-weight: 800 !important;
    text-transform: uppercase;
    letter-spacing: .6px;
    padding: 9px 12px !important;
    white-space: nowrap;
    border-bottom: 2px solid var(--svc-gold-deep) !important;
}
.data-table tbody td {
    padding: 7px 12px !important;
    font-size: .85rem;
    vertical-align: middle;
    border-bottom: 1px solid var(--svc-line);
}
.data-table tbody tr:nth-child(even) { background: rgba(255,255,255,.025); }
.data-table tbody tr:hover { background: rgba(232,199,102,.07); }
.data-table code {
    background: rgba(232,199,102,.10);
    color: var(--svc-gold);
    padding: 2px 6px;
    border-radius: 4px;
    font-size: .78rem;
    font-weight: 700;
}

/* ===== Badges ===== */
.badge { padding: 2px 8px !important; font-size: .7rem !important; font-weight: 700; border-radius: 999px; letter-spacing: .2px; }

/* ===== Buttons ===== */
.btn { padding: 7px 14px; font-size: .82rem; font-weight: 700; border-radius: 6px; transition: transform .12s, box-shadow .12s, filter .12s; }
.btn:hover { transform: translateY(-1px); filter: brightness(1.08); }
.btn-primary { background: linear-gradient(135deg, #F0D27A, var(--svc-gold-deep)) !important; color: #1A1305 !important; border: 0 !important; box-shadow: 0 2px 6px rgba(184,146,58,.35); }
.btn-sm { padding: 4px 10px !important; font-size: .75rem !important; }
.btn-lg { padding: 9px 20px !important; font-size: .9rem !important; }

/* ===== Stat cards (reports) ===== */
.stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px !important; margin-bottom: 0 !important; }
.stat-card { padding: 12px 14px !important; border: 1px solid var(--svc-line); border-top: 3px solid var(--svc-gold); border-radius: 8px; background: var(--svc-navy-700); }
.stat-title { font-size: .7rem !important; font-weight: 800; text-transform: uppercase; letter-spacing: .6px; color: var(--svc-muted) !important; }
.stat-value { font-size: 1.45rem !important; font-weight: 800 !important; margin-top: 2px; }

/* ===== Forms & modals: compact ===== */
.form-group { margin-bottom: 10px !important; }
.form-label { font-size: .75rem !important; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; color: var(--svc-gold) !important; margin-bottom: 3px !important; }
.form-control { padding: 7px 10px !important; font-size: .85rem !important; border-radius: 6px; }
.form-control:focus { border-color: var(--svc-gold) !important; box-shadow: 0 0 0 2px rgba(232,199,102,.18) !important; outline: 0; }
textarea.form-control { min-height: 60px; }
.modal-header { padding: 10px 16px !important; background: linear-gradient(90deg, var(--svc-navy-700), var(--svc-navy-800)); border-bottom: 2px solid var(--svc-gold-deep) !important; }
.modal-title { margin: 0; font-size: 1rem !important; font-weight: 800; color: var(--svc-gold); }
.modal-body { padding: 14px 16px !important; }
.modal-footer { padding: 10px 16px !important; gap: 8px; border-top: 1px solid var(--svc-line); }
.form-grid-2 { gap: 12px !important; }
.form-grid-3 { gap: 12px !important; }
.form-grid-2, .form-grid-3 { margin-bottom: 12px !important; }

/* ===== Order creation: line items ===== */
.service-item-row { margin-bottom: 8px !important; gap: 8px !important; padding: 8px 10px; background: var(--svc-navy-800); border: 1px solid var(--svc-line); border-radius: 6px; }
#service-items-container + .btn { margin-bottom: 12px !important; }
.card > form > h3 {
    font-size: .85rem !important;
    margin: 0 0 10px 0 !important;
    padding: 6px 10px !important;
    text-transform: uppercase;
    letter-spacing: .6px;
    color: var(--svc-gold);
    background: var(--svc-navy-700);
    border-left: 3px solid var(--svc-gold) !important;
    border-bottom: 0 !important;
    border-radius: 4px;
}

/* ===== Reports side panel headings ===== */
.card > h3 { font-size: .9rem !important; margin: 0 0 12px 0 !important; color: var(--svc-gold); text-transform: uppercase; letter-spacing: .5px; }
.card > div[style*="padding: 20px; border-bottom"] {
    padding: 9px 14px !important;
    background: linear-gradient(180deg, #1B2740, #131C30);
    border-bottom: 2px solid var(--svc-gold-deep) !important;
}
.card > div[style*="padding: 20px; border-bottom"] h3 { font-size: .9rem !important; margin: 0; color: var(--svc-gold); text-transform: uppercase; letter-spacing: .5px; }
</style>