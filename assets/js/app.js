/**
 * Mini CRM - Interactive UI Helpers
 */
document.addEventListener('DOMContentLoaded', function () {
    // 1. Mobile Sidebar Toggle
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    if (menuToggle && sidebar) {
        menuToggle.addEventListener('click', function () {
            sidebar.classList.toggle('open');
        });
    }

    // 2. Toggle Form Panel (Contacts, Leads, Follow-ups, Users)
    document.querySelectorAll('[data-toggle-panel]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const target = document.getElementById(btn.dataset.togglePanel);
            if (target) {
                target.classList.toggle('hidden');
            }
        });
    });

    // 3. Toggle Lost Reason field when Pipeline Status is "Lost"
    const pipelineSelect = document.getElementById('leadPipelineStatus');
    const lostReasonGroup = document.getElementById('lostReasonGroup');
    if (pipelineSelect && lostReasonGroup) {
        function syncLostReason() {
            if (pipelineSelect.value === 'Lost') {
                lostReasonGroup.classList.remove('hidden');
            } else {
                lostReasonGroup.classList.add('hidden');
            }
        }
        pipelineSelect.addEventListener('change', syncLostReason);
        syncLostReason();
    }

    // 4. Toggle Company Name requirement/visibility on Contact Type
    const contactTypeSelect = document.getElementById('contactTypeSelect');
    const companyNameInput = document.getElementById('companyNameInput');
    if (contactTypeSelect && companyNameInput) {
        function syncContactType() {
            if (contactTypeSelect.value === 'Company') {
                companyNameInput.placeholder = 'Nama perusahaan / instansi';
            } else {
                companyNameInput.placeholder = 'Opsional untuk perorangan';
            }
        }
        contactTypeSelect.addEventListener('change', syncContactType);
        syncContactType();
    }

    // 5. Auto-hide flash/alert notification boxes after 4 seconds
    document.querySelectorAll('.alert').forEach(function (alertEl) {
        setTimeout(function () {
            alertEl.style.transition = 'opacity 0.4s ease, transform 0.4s ease';
            alertEl.style.opacity = '0';
            alertEl.style.transform = 'translateY(-6px)';
            setTimeout(function () {
                alertEl.remove();
            }, 400);
        }, 4000);
    });
});
