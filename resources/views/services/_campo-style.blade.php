@once
<style>
/* Sinorb Campo + Esmeralda — Portais de Serviços (100% variáveis globais) */
.services-campo{grid-column:1/-1;display:grid;gap:1rem;width:100%;min-width:0;color:var(--ui-color-text);font-family:var(--ui-font-sans);font-size:.875rem;line-height:1.5}
.services-campo>*{min-width:0;max-width:100%}
.services-campo h1{font-size:clamp(1.35rem,2.5vw,1.85rem);font-weight:800;line-height:1.18;letter-spacing:-.03em}
.services-campo h2{font-weight:750;line-height:1.28}
.services-campo :is(input,select,textarea){color:var(--ui-color-text);background:var(--ui-color-surface);border-color:var(--ui-color-border-strong,var(--ui-color-border));border-radius:var(--ui-radius-control,12px);font-family:var(--ui-font-sans);font-size:.875rem;min-height:44px}
.services-campo :is(input,select,textarea):focus-visible{outline:2px solid var(--ui-color-focus-ring,var(--ui-color-primary));outline-offset:2px}
.services-campo :is(input[type=checkbox],input[type=radio]){min-height:0;accent-color:var(--ui-color-primary)}
.services-campo :is(button,a,input,select,textarea){transition:background-color .16s,color .16s,border-color .16s,box-shadow .16s,filter .16s,transform .16s}
.services-campo :is(button,a):focus-visible{outline:2px solid var(--ui-color-focus-ring,var(--ui-color-primary));outline-offset:2px}
.services-campo :is(button:disabled,input:disabled,select:disabled){opacity:.56;cursor:not-allowed}
.services-campo :is(.primary,.sg-primary,.btn-primary){background:var(--theme-gradient-brand,var(--ui-color-primary))!important;border-color:transparent!important;color:var(--theme-on-emerald,var(--ui-color-surface))!important;box-shadow:var(--ui-shadow-primary,none)}
.services-campo :is(.primary,.sg-primary,.btn-primary):hover:not(:disabled){filter:brightness(1.06);color:var(--theme-on-emerald,var(--ui-color-surface))!important}
.services-campo .campo-button--accent{background:var(--theme-accent,var(--ui-color-accent))!important;border-color:transparent!important;color:var(--theme-on-accent,var(--ui-color-text))!important}
.services-campo :is(.service-builder,.catalog-workspace,.catalog-config,.provider-preview,.providers-workspace,.provider-form-page,.reports-workspace,.agreements-workspace,.sim-workspace,.simulation-result){width:100%;max-width:none;margin-inline:0}
.services-campo :is(.service-builder,.catalog-workspace,.catalog-config,.provider-preview,.providers-workspace,.provider-form-page,.reports-workspace,.agreements-workspace,.sim-workspace,.simulation-result)>header:first-of-type{position:relative;overflow:hidden;background:var(--theme-gradient-hero,var(--ui-color-primary));border:1px solid color-mix(in srgb,var(--theme-accent,var(--ui-color-accent)) 18%,transparent);color:var(--theme-hero-text,var(--ui-color-surface));padding:clamp(1.1rem,3vw,1.6rem);border-radius:var(--ui-radius-hero,1.5rem);box-shadow:var(--ui-shadow-primary,var(--ui-shadow-sm))}
.services-campo > * > header:first-of-type h1{color:var(--theme-hero-text,var(--ui-color-surface))}
.services-campo > * > header:first-of-type :is([class$="-head-copy"],[class$="-header-copy"],[class$="-heading-copy"]) :is(h1,h2,strong,p,small){color:var(--theme-hero-text,var(--ui-color-surface))}
.services-campo > * > header:first-of-type :is([class$="-head-copy"],[class$="-header-copy"],[class$="-heading-copy"]) :is(p,small){opacity:.82}
.services-campo > * > header:first-of-type :is(.rp-period,.ag-head-stat){color:var(--ui-color-text);background:var(--ui-color-surface);border-color:var(--ui-color-border)}
.services-campo > * > header:first-of-type :is(.rp-period,.ag-head-stat) strong{color:var(--ui-color-text);opacity:1}
.services-campo > * > header:first-of-type :is(.rp-period,.ag-head-stat) small{color:var(--ui-color-text-secondary);opacity:1}
.services-campo dialog{margin:auto;max-height:90dvh;border-radius:22px;overscroll-behavior:contain;color:var(--ui-color-text);background:var(--ui-color-surface);border:1px solid var(--ui-color-border);box-shadow:var(--ui-shadow-lg)}
.services-campo dialog::backdrop{background:var(--ui-color-backdrop,var(--ui-color-overlay));backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px)}
.services-campo dialog[open]{animation:services-dialog-enter .18s cubic-bezier(.16,1,.3,1)}
.services-campo :is(th,td){border-color:var(--ui-color-border)}
.services-campo th{font-size:.74rem;font-weight:750}
.services-campo td{font-size:.82rem}
.services-campo :is(.ph-duotone,.ph){font-weight:400;font-style:normal;line-height:1}
@keyframes services-dialog-enter{from{opacity:0;transform:translateY(10px) scale(.98)}to{opacity:1;transform:translateY(0) scale(1)}}
@media(max-width:767px){.services-campo{padding-bottom:calc(6.5rem + env(safe-area-inset-bottom))}}
@media(max-width:640px){.services-campo{gap:.75rem}.services-campo dialog{inset:auto 0 0;margin:0;width:100%;max-width:100%;border-radius:22px 22px 0 0;border-bottom:0;max-height:90dvh}.services-campo :is(input,select,textarea){font-size:1rem}}
@media(prefers-reduced-motion:reduce){.services-campo *{animation:none!important;transition:none!important}}
</style>
@endonce
