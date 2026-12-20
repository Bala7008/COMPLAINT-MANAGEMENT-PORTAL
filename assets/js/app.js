/**
 * CampusResolve — Shared Client-Side Interactions
 */

document.addEventListener('DOMContentLoaded', () => {
    // 1. Mobile Sidebar Toggle
    const sidebar = document.getElementById('portalSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const openBtn = document.getElementById('sidebarToggleBtn');
    const closeBtn = document.getElementById('sidebarCloseBtn');

    const closeSidebar = () => {
        sidebar?.classList.remove('open');
        backdrop?.classList.remove('show');
    };

    openBtn?.addEventListener('click', () => {
        sidebar?.classList.add('open');
        backdrop?.classList.add('show');
    });
    closeBtn?.addEventListener('click', closeSidebar);
    backdrop?.addEventListener('click', closeSidebar);

    // 2. Password Visibility Toggle
    document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-toggle-password');
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) return;
            const isPwd = input.type === 'password';
            input.type = isPwd ? 'text' : 'password';
            const icon = btn.querySelector('i');
            if (icon) {
                icon.classList.toggle('bi-eye', !isPwd);
                icon.classList.toggle('bi-eye-slash', isPwd);
            }
        });
    });

    // 3. Demo Credential Autofill (Login Page, Dev Mode Only)
    document.querySelectorAll('.demo-fill-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            const emailInput = document.getElementById('email');
            const passInput = document.getElementById('password');
            if (emailInput && passInput) {
                emailInput.value = btn.getAttribute('data-email') || '';
                passInput.value = btn.getAttribute('data-pass') || '';
                emailInput.focus();
            }
        });
    });

    // 4. Confirm Dialogs for Sensitive Actions
    document.querySelectorAll('[data-confirm]').forEach((el) => {
        el.addEventListener('click', (e) => {
            const msg = el.getAttribute('data-confirm') || 'Are you sure you want to proceed?';
            if (!window.confirm(msg)) {
                e.preventDefault();
            }
        });
    });

    // 5. Print-Friendly Report Buttons
    document.querySelectorAll('[data-print-page]').forEach((btn) => {
        btn.addEventListener('click', () => window.print());
    });

    // 6. Live Character Counters on Complaint Submission Form
    const bindCounter = (inputId, counterId) => {
        const input = document.getElementById(inputId);
        const counter = document.getElementById(counterId);
        if (!input || !counter) return;
        const update = () => { counter.textContent = String(input.value.length); };
        input.addEventListener('input', update);
        update();
    };
    bindCounter('subject', 'subjectCount');
    bindCounter('description', 'descCount');

    // 7. Client-Side File Upload Validation & Preview
    const fileInput = document.getElementById('attachments');
    const previewList = document.getElementById('filePreviewList');
    if (fileInput && previewList) {
        const allowedExt = new Set(['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'txt']);
        const maxBytes = 5 * 1024 * 1024;
        const maxFiles = 3;

        fileInput.addEventListener('change', () => {
            previewList.innerHTML = '';
            const files = Array.from(fileInput.files || []);
            if (files.length > maxFiles) {
                const warn = document.createElement('div');
                warn.className = 'alert alert-danger py-1 px-2 small mb-0';
                warn.textContent = `Please select no more than ${maxFiles} files.`;
                previewList.appendChild(warn);
                fileInput.value = '';
                return;
            }

            files.forEach((f) => {
                const ext = (f.name.split('.').pop() || '').toLowerCase();
                const row = document.createElement('div');
                const sizeMb = (f.size / (1024 * 1024)).toFixed(2);
                const invalidExt = !allowedExt.has(ext);
                const tooBig = f.size > maxBytes;

                row.className = 'd-flex justify-content-between align-items-center px-2 py-1 rounded border small ' +
                    (invalidExt || tooBig ? 'bg-danger-subtle border-danger-subtle text-danger' : 'bg-light');

                const nameSpan = document.createElement('span');
                nameSpan.className = 'text-truncate me-2';
                nameSpan.textContent = f.name;

                const metaSpan = document.createElement('span');
                metaSpan.className = 'flex-shrink-0 extra-small';
                if (invalidExt) {
                    metaSpan.textContent = `Unsupported type (.${ext})`;
                } else if (tooBig) {
                    metaSpan.textContent = `Too large (${sizeMb} MB > 5 MB)`;
                } else {
                    metaSpan.textContent = `${sizeMb} MB`;
                }

                row.appendChild(nameSpan);
                row.appendChild(metaSpan);
                previewList.appendChild(row);
            });
        });
    }

    // 8. Auto-dismiss Success/Info Flash Alerts after 6s
    setTimeout(() => {
        document.querySelectorAll('.alert-success.alert-dismissible, .alert-info.alert-dismissible').forEach((el) => {
            if (typeof bootstrap !== 'undefined' && bootstrap.Alert) {
                bootstrap.Alert.getOrCreateInstance(el).close();
            }
        });
    }, 6000);
});
