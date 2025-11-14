(function () {
    "use strict";

    // =================================================================
    // === CONFIGURACIÓN Y GLOBALES ===
    // =================================================================
    const G = window.kcGlobals || {};
    const ajaxUrl = G.ajaxUrl || "/wp-admin/admin-ajax.php";

    // =================================================================
    // === LÓGICA DE DETECCIÓN DE ENCOUNTER ID ===
    // =================================================================
    function extractId(str) {
        if (!str) return null;
        const s = String(str);
        let m =
            s.match(/[?&#]\s*encounter_id\s*=\s*(\d+)/i) ||
            s.match(/[?&#]\s*id\s*=\s*(\d+)/i) ||
            s.match(/\bencounter_id\s*=\s*(\d+)/i) ||
            s.match(/\bid\s*=\s*(\d+)/i) ||
            s.match(/(?:encounter|consulta|encuentro)[\/#=-]+(\d+)/i);
        return m ? m[1] : null;
    }

    window.__KC_LAST_ENCOUNTER_ID__ = window.__KC_LAST_ENCOUNTER_ID__ || null;
    (function hookNet() {
        try {
            const _open = XMLHttpRequest.prototype.open;
            const _send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (m, u) {
                this.__kc_url = u;
                return _open.apply(this, arguments);
            };
            XMLHttpRequest.prototype.send = function (b) {
                try {
                    const id = extractId(this.__kc_url) || extractId(typeof b === "string" ? b : "");
                    if (id) window.__KC_LAST_ENCOUNTER_ID__ = id;
                } catch { }
                return _send.apply(this, arguments);
            };
            if (window.fetch) {
                const _f = window.fetch;
                window.fetch = function (input, init) {
                    try {
                        const url = typeof input === "string" ? input : (input && input.url) || "";
                        const body = init && typeof init.body === "string" ? init.body : "";
                        const id = extractId(url) || extractId(body);
                        if (id) window.__KC_LAST_ENCOUNTER_ID__ = id;
                    } catch { }
                    return _f.apply(this, arguments);
                };
            }
        } catch { }
    })();

    function findEncounterId() {
        if (window.__KC_LAST_ENCOUNTER_ID__) return window.__KC_LAST_ENCOUNTER_ID__;
        const el = document.querySelector("[data-encounter-id]");
        if (el) return el.getAttribute("data-encounter-id");
        const hidden = document.querySelector('[name="encounter_id"],#encounter_id,input[data-name="encounter_id"]');
        if (hidden && hidden.value) return hidden.value;
        const qs = new URLSearchParams(window.location.search);
        if (qs.get("encounter_id")) return qs.get("encounter_id");
        if (qs.get("id")) return qs.get("id");
        const hid = extractId(window.location.hash || "");
        if (hid) return hid;
        try {
            const entries = performance.getEntriesByType("resource");
            for (let i = entries.length - 1; i >= 0; i--) {
                const id = extractId(entries[i].name || "");
                if (id) return id;
            }
        } catch { }
        return null;
    }

    // =================================================================
    // === LÓGICA DE INYECCIÓN DEL BOTÓN ===
    // =================================================================
    function injectButtonOnce() {
        const allSummaryButtons = document.querySelectorAll('.js-kc-open-summary');
        if (allSummaryButtons.length > 1) {
            for (let i = 1; i < allSummaryButtons.length; i++) {
                if (allSummaryButtons[i].textContent.includes('Resumen de atención')) {
                    allSummaryButtons[i].remove();
                }
            }
        }
        const buttons = Array.from(document.querySelectorAll("button,a,[role='button']")).filter(
            (el) => !el.closest(".kc-modal")
        );
        const originalSummaryBtn = buttons.find(el => {
            const t = (el.textContent || "").trim().toLowerCase();
            const isSummary = (t.includes("resumen") && (t.includes("atención") || t.includes("atencion")));
            return isSummary && !el.matches('[data-kc-summary-btn="1"]');
        });
        if (originalSummaryBtn) {
            const clone = originalSummaryBtn.cloneNode(true);
            clone.setAttribute("data-kc-summary-btn", "1");
            if (!clone.classList.contains('js-kc-open-summary')) {
                clone.classList.add('js-kc-open-summary');
            }
            originalSummaryBtn.parentNode.replaceChild(clone, originalSummaryBtn);
            return;
        }
        if (document.querySelector('[data-kc-summary-btn="1"]')) {
            return;
        }
        const refBtn = buttons.find((el) => {
            const t = (el.textContent || "").toLowerCase();
            return t.includes("detalle") && t.includes("factura");
        });
        if (!refBtn) return;
        const clone = refBtn.cloneNode(true);
        Array.from(clone.attributes).forEach((a) => {
            if (/^data\-v\-/.test(a.name) || /^ @/.test(a.name) || /^v\-/.test(a.name)) clone.removeAttribute(a.name);
        });
        clone.setAttribute("data-kc-summary-btn", "1");
        clone.setAttribute("aria-label", "Abrir Resumen de Atención");
        clone.className = (clone.className || "") + " js-kc-open-summary";
        const currentId = findEncounterId();
        if (currentId) clone.setAttribute("data-encounter-id", currentId);
        const hasIco = clone.querySelector("i");
        if (hasIco) {
            const ico = hasIco.cloneNode(true);
            clone.innerHTML = "";
            clone.appendChild(ico);
            clone.appendChild(document.createTextNode(" Resumen de Atención"));
        } else {
            clone.textContent = "Resumen de Atención";
        }
        refBtn.parentNode.insertBefore(clone, refBtn.nextSibling);
    }

    // =================================================================
    // === LÓGICA DEL MODAL (Versión con PDF en Backend) ===
    // =================================================================

    function getModalSkeletonHTML() {
        const loaderHTML = `
            <div class="kc-summary-loader" style="display: flex; justify-content: center; align-items: center; height: 200px; min-height: 150px;">
                <svg width="50" height="50" viewBox="0 0 50 50" xmlns="http://www.w3.org/2000/svg" stroke="#007bff">
                    <g fill="none" fill-rule="evenodd" stroke-width="2">
                        <circle cx="25" cy="25" r="1"><animate attributeName="r" begin="0s" dur="1.8s" values="1; 20" calcMode="spline" keyTimes="0; 1" keySplines="0.165, 0.84, 0.44, 1" repeatCount="indefinite" /><animate attributeName="stroke-opacity" begin="0s" dur="1.8s" values="1; 0" calcMode="spline" keyTimes="0; 1" keySplines="0.3, 0.61, 0.355, 1" repeatCount="indefinite" /></circle>
                        <circle cx="25" cy="25" r="1"><animate attributeName="r" begin="-0.9s" dur="1.8s" values="1; 20" calcMode="spline" keyTimes="0; 1" keySplines="0.165, 0.84, 0.44, 1" repeatCount="indefinite" /><animate attributeName="stroke-opacity" begin="-0.9s" dur="1.8s" values="1; 0" calcMode="spline" keyTimes="0; 1" keySplines="0.3, 0.61, 0.355, 1" repeatCount="indefinite" /></circle>
                    </g>
                </svg>
            </div>`;
        return `
            <div class="kc-modal kc-modal-summary" role="dialog" aria-modal="true">
                <div class="kc-modal__dialog">
                    <div class="kc-modal__header">
                        <h3>Resumen de atención</h3>
                        <button type="button" class="kc-modal__close js-kc-summary-close" aria-label="Cerrar">×</button>
                    </div>
                    <div class="kc-modal__body">${loaderHTML}</div>
                    <div class="kc-modal__footer">
                        <button type="button" class="button button-secondary js-kc-summary-email" disabled><span class="dashicons dashicons-email"></span> Correo electrónico</button>
                        <button type="button" class="button button-secondary js-kc-summary-pdf" disabled><span class="dashicons dashicons-pdf"></span> PDF</button>
                        <button type="button" class="button button-primary js-kc-summary-close"><span class="dashicons dashicons-no"></span> Cerrar</button>
                    </div>
                </div>
            </div>`;
    }

    function getModalBodyHTML(data) {
        const { encounter, patient, doctor, clinic, diagnoses, orders, indications, prescriptions } = data;
        const escapeHTML = (str) => {
            if (!str) return '';
            return String(str).replace(/[&<>"']/g, (match) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[match]));
        };
        let dobOut = escapeHTML(patient.dob);
        if (patient.dob) {
            try {
                const dob = new Date(patient.dob);
                const ref = encounter.encounter_date ? new Date(encounter.encounter_date) : new Date();
                let age = ref.getFullYear() - dob.getFullYear();
                const m = ref.getMonth() - dob.getMonth();
                if (m < 0 || (m === 0 && ref.getDate() < dob.getDate())) age--;
                dobOut = `${escapeHTML(patient.dob)} (${age} años)`;
            } catch (e) { /* usar dob como viene */ }
        }
        const diagnosesHTML = (diagnoses && diagnoses.length > 0) ? diagnoses.map(d => `<li>${escapeHTML(d.title)}</li>`).join('') : '<li>No se encontraron registros</li>';
        const indicationsHTML = (indications && indications.length > 0) ? indications.map(i => `<li>${escapeHTML(i.title)}</li>`).join('') : '<li>No se encontraron registros</li>';
        const ordersHTML = (orders && orders.length > 0) ? orders.map(o => `<li>${escapeHTML(o.title)}</li>`).join('') : '<li>No se encontraron registros</li>';
        const prescriptionsHTML = (prescriptions && prescriptions.length > 0) ? prescriptions.map(p => `<tr><td>${escapeHTML(p.name)}</td><td>${escapeHTML(p.frequency)}</td><td>${escapeHTML(p.duration)}</td><td>${escapeHTML(p.instruction)}</td></tr>`).join('') : '<tr><td colspan="4">No se encontró receta</td></tr>';
        return `
            <section class="kc-card"><div class="kc-card__header">Detalles del paciente</div><div class="kc-card__body"><div class="kc-grid kc-grid-3">
                <div><strong>Nombre:</strong> ${escapeHTML(patient.name)}</div>
                <div><strong>C.I.:</strong> ${escapeHTML(patient.dni)}</div>
                <div><strong>Correo:</strong> ${escapeHTML(patient.email)}</div>
                <div><strong>Género:</strong> ${patient.gender === 'male' ? 'Masculino' : 'Femenino'}</div>
                <div class="kc-nowrap"><strong>Fecha de nacimiento:</strong> ${dobOut}</div>
            </div></div></section>
            <section class="kc-card"><div class="kc-card__header">Detalles de la consulta</div><div class="kc-card__body"><div class="kc-grid kc-grid-3">
                <div><strong>Fecha:</strong> ${escapeHTML(encounter.encounter_date || encounter.date)}</div>
                <div><strong>Clínica:</strong> ${escapeHTML(clinic.name)}</div>
                <div><strong>Doctor:</strong> ${escapeHTML(doctor.name)}</div>
                <div class="kc-grid-span-3"><strong>Descripción:</strong> ${escapeHTML(encounter.description)}</div>
            </div></div></section>
            <section class="kc-card"><div class="kc-card__header">Diagnóstico(s)</div><div class="kc-card__body"><ul class="kc-list">${diagnosesHTML}</ul></div></section>
            <section class="kc-card"><div class="kc-card__header">Indicaciones</div><div class="kc-card__body"><ul class="kc-list">${indicationsHTML}</ul></div></section>
            <section class="kc-card"><div class="kc-card__header">Órdenes clínicas</div><div class="kc-card__body"><ul class="kc-list">${ordersHTML}</ul></div></section>
            <section class="kc-card"><div class="kc-card__header">Receta médica</div><div class="kc-card__body"><table class="kc-table">
                <thead><tr><th>Nombre</th><th>Frecuencia</th><th>Duración</th><th>Indicación</th></tr></thead>
                <tbody>${prescriptionsHTML}</tbody>
            </table></div></section>`;
    }

    function populateModal(modal, data) {
        const modalBody = modal.querySelector('.kc-modal__body');
        if (!modalBody) return;
        modalBody.innerHTML = getModalBodyHTML(data);
        
        modal.dataset.encounterId = data.encounter.id || '';
        
        const pdfButton = modal.querySelector('.js-kc-summary-pdf');
        if (pdfButton) {
            pdfButton.disabled = false;
            pdfButton.addEventListener('click', () => {
                const encounterId = modal.dataset.encounterId;
                if (encounterId) {
                    // Volvemos a la lógica de abrir el endpoint del backend en una nueva pestaña
                    const pdfUrl = `${ajaxUrl}?action=kc_generate_summary_pdf&encounter_id=${encounterId}&_wpnonce=${G.nonce}`;
                    window.open(pdfUrl, '_blank');
                }
            });
        }

        const emailButton = modal.querySelector('.js-kc-summary-email');
        if(emailButton) emailButton.disabled = false;
    }

    function openSummaryModal(id) {
        if (!id) id = findEncounterId();
        if (!id) {
            console.error("Kivicare Summary: No se pudo detectar el ID del encuentro.");
            alert("No se pudo detectar el ID del encuentro para generar el resumen.");
            return;
        }
        const oldModal = document.querySelector(".kc-modal.kc-modal-summary");
        if (oldModal) oldModal.remove();
        const wrap = document.createElement("div");
        wrap.innerHTML = getModalSkeletonHTML();
        document.body.appendChild(wrap);
        const modal = document.querySelector(".kc-modal.kc-modal-summary");
        const cleanup = () => {
            const modal = document.querySelector(".kc-modal.kc-modal-summary");
            if (modal) modal.remove();
            document.removeEventListener("keydown", escListener);
        };
        const escListener = (e) => { if (e.key === "Escape") cleanup(); };
        modal.querySelectorAll(".js-kc-summary-close").forEach(b => b.addEventListener("click", cleanup));
        modal.addEventListener("click", (e) => { if (e.target === modal) cleanup(); });
        document.addEventListener("keydown", escListener);
        const url = `${ajaxUrl}?action=kc_get_summary_data&encounter_id=${encodeURIComponent(id)}`;
        fetch(url, { credentials: "include", headers: { "Content-Type": "application/json" } })
            .then(response => {
                if (!response.ok) throw new Error(`Error de red: ${response.statusText}`);
                return response.json();
            })
            .then(json => {
                if (!json.success) throw new Error(json.data.message || 'Error al cargar los datos del resumen.');
                populateModal(modal, json.data);
            })
            .catch(err => {
                console.error("Kivicare Summary Error:", err);
                const body = modal.querySelector(".kc-modal__body");
                if (body) body.innerHTML = `<div style="padding: 20px; text-align: center; color: red;">${err.message}</div>`;
            });
    }

    // =================================================================
    // === INICIALIZACIÓN Y LISTENERS ===
    // =================================================================
    document.addEventListener("click", (e) => {
        const btn = e.target.closest('[data-kc-summary-btn="1"]');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();
        const id = btn.getAttribute("data-encounter-id") || findEncounterId();
        openSummaryModal(id);
    }, true);

    function boot() {
        injectButtonOnce();
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", boot);
    } else {
        boot();
    }

    const mo = new MutationObserver(() => injectButtonOnce());
    mo.observe(document.documentElement, { childList: true, subtree: true });

})();