<style>
    .admin-muted { color: var(--ui-color-text-secondary, rgb(var(--gray-500))); }
    .admin-success { color: var(--ui-color-success-strong, #177c43); }
    .admin-info { color: var(--ui-color-info-strong, #285fa9); }
    .admin-warning { color: var(--ui-color-warning-strong, #975f0f); }
    .admin-danger { color: var(--ui-color-danger-strong, #a43d3d); }
    .admin-icon-success { color: var(--ui-color-success-strong, #177c43); background: var(--ui-color-success-soft, #edf8f1); }
    .admin-icon-info { color: var(--ui-color-info-strong, #285fa9); background: var(--ui-color-info-soft, #eef4ff); }
    .admin-icon-warning { color: var(--ui-color-warning-strong, #975f0f); background: var(--ui-color-warning-soft, #fff7e8); }
    .admin-icon-danger { color: var(--ui-color-danger-strong, #a43d3d); background: var(--ui-color-danger-soft, #fff1f1); }
    .admin-icon-violet { color: var(--ui-color-violet-strong, #6b3fb5); background: var(--ui-color-violet-soft, #f4f0fe); }
    .admin-summary { margin-bottom: 1.5rem; padding: .75rem 1rem; background: var(--ui-color-surface-soft, rgb(var(--gray-50))); border: 1px solid var(--ui-color-border, rgb(var(--gray-200))); border-radius: var(--ui-radius-lg, .75rem); }
    .dark :is(.admin-icon-success, .admin-icon-warning, .admin-icon-info, .admin-icon-violet, .admin-icon-danger, .admin-summary) {
        background: var(--ui-color-surface-soft, rgb(var(--gray-800)));
        border-color: var(--ui-color-border, rgb(var(--gray-700)));
    }
    .dark :is(.admin-success, .admin-icon-success) { color: var(--ui-color-success-strong, #b2e1c0); }
    .dark :is(.admin-info, .admin-icon-info) { color: var(--ui-color-info-strong, #b6d7ef); }
    .dark :is(.admin-warning, .admin-icon-warning) { color: var(--ui-color-warning-strong, #f3d29c); }
    .dark :is(.admin-danger, .admin-icon-danger) { color: var(--ui-color-danger-strong, #ffb4b4); }
    .dark .admin-icon-violet { color: var(--ui-color-violet-strong, #d8c1ff); }
    .dark .admin-muted { color: var(--ui-color-text-secondary, rgb(var(--gray-300))); }
</style>
