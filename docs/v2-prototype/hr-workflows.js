(function (root) {
    'use strict';
    const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const label = key => NorthwestHrUI.label(key);
    const titles = Object.fromEntries(Object.entries(NorthwestHrUI.sections).map(([key,value])=>[key,value.title]));
    class HrWorkflows {
        constructor(api,onNavigate=null) { this.api = api; this.onNavigate=onNavigate; }
        async render(host, kind, self = false, page = 1, expiry = 'all', filter = 'all') {
            host.classList.add('hr-workflows','hr-surface','finance-surface');
            host.innerHTML = '<p role="status">Loading HR workspace…</p>';
            if (kind === 'self-service') return this.selfService(host);
            try {
                const suffix = '?self=' + (self ? '1' : '0');
                const [form, data] = await Promise.all([this.api.request('hr-workflows/' + kind + '/form' + suffix), this.api.request('hr-workflows/' + kind + suffix + '&page=' + page + '&expiry=' + expiry + '&state=' + filter)]);
                const money = row => row.values.monthly_gross_minor !== undefined ? (row.values.monthly_gross_minor / 100).toFixed(2) + ' MYR monthly gross' : row.values.net_minor !== undefined ? (row.values.net_minor / 10 ** row.values.precision).toFixed(row.values.precision) + ' ' + row.values.currency : row.values.amount || '';
                host.innerHTML = '<div class="heading"><div><h2>' + esc(titles[kind]) + '</h2><p class="muted">' + (self ? 'Your private employee records.' : NorthwestHrUI.sections[kind]?.description || 'Manage staff records and review submitted entries.') + '</p></div>' + (form.can_create ? '<button class="btn primary" data-create>' + esc(({compensation:'Set Up Salary','payroll-rules':'New Configuration',payroll:'Create Payroll Run',checklists:'New Checklist',attendance:'Add Timesheet',documents:'Upload Document',expenses:'New Expense Claim'})[kind]) + '</button>' : '') + '</div><div class="actions" data-related></div>'
                    + (kind === 'payroll' ? '<p class="notice">Automatic payroll loads the employee’s latest effective saved compensation, prorates the period and calculates supported 2026 Malaysia statutory contributions. Complete compensation and YTD setup first. Approval does not initiate payment or remittance.</p>' : '')
                    + (kind === 'documents' ? '<p class="notice">Private documents and expiry reminders. Upload a replacement as a new version to preserve history.</p>' : '')
                    + '<div class="tablewrap hr-record-table" tabindex="0" role="region" aria-label="HR records"><table><thead><tr><th>Reference</th><th>Staff Member / Configuration</th><th>Details</th><th>Status</th><th>Actions</th></tr></thead><tbody>' + data.rows.map(row => '<tr><td>#' + row.id + '</td><td>' + esc(row.employee || row.values.title) + '</td><td>' + esc(row.values.title || row.values.starts_at || row.values.period_from || '') + (row.values.worked_minutes ? ' · ' + esc(row.values.worked_minutes) + ' minutes worked' : '') + (money(row) ? ' · ' + esc(money(row)) : '') + (row.expiry_status ? ' · ' + esc(row.expiry_status) + ' (' + esc(row.values.expires_on) + ')' : '') + '</td><td>' + NorthwestHrUI.status(row.state) + '</td><td><button class="btn" data-view="' + row.id + '">View Details</button>' + (!self && row.can_delete ? '<button class="btn danger" data-delete="' + row.id + '">Delete</button>' : '') + '</td></tr>').join('') + '</tbody></table></div>' + (!data.rows.length ? '<div class="module-empty"><h3>No Records Yet</h3><p>New records will appear here. Use the action above to get started when you have access.</p></div>' : '')
                    + '<div class="module-pagination"><button class="btn" data-prev ' + (page === 1 ? 'disabled' : '') + '>Previous</button><span>Page ' + page + '</span><button class="btn" data-next ' + (!data.has_next ? 'disabled' : '') + '>Next</button><button class="btn" data-refresh>Refresh</button></div>';
                if (form.manage && ['compensation','payroll'].includes(kind)) host.querySelector('.heading').insertAdjacentHTML('afterend','<div class="hr-process"><span>1. Add Staff Profile</span><span>2. Set Up Salary &amp; Allowances</span><span>3. Create Payroll Run</span><p>Staff profiles hold employment details. Salary Setup holds pay and statutory information. Payroll Runs calculate a specific pay period.</p></div>');
                if(kind==='expenses')host.querySelector('.heading').insertAdjacentHTML('afterend','<p class="notice">Submit a claim with its receipt for approval. Approval records the decision; it does not transfer money or mark the claim as paid.</p>');
                if(['expenses','attendance','payroll'].includes(kind)) {
                    host.querySelector('.heading').insertAdjacentHTML('afterend','<div class="workspace-tabs" role="tablist" aria-label="Approval status">'+[['all','Default'],...(kind==='payroll'?[['draft','Draft']]:[]),['submitted','Awaiting Review'],['approved','Approved'],['rejected','Rejected'],['withdrawn','Withdrawn']].map(([key,label])=>'<button role="tab" aria-selected="'+(key===filter)+'" data-approval-status="'+key+'">'+label+'</button>').join('')+'</div>');
                    host.querySelectorAll('[data-approval-status]').forEach(b=>b.onclick=()=>this.render(host,kind,self,1,expiry,b.dataset.approvalStatus));
                }
                const related = host.querySelector('[data-related]');
                const addRelated = (text, next, own = self) => { const button = document.createElement('button'); button.className = 'btn'; button.textContent = text; button.onclick = () => !own && this.onNavigate ? this.onNavigate(next) : this.render(host, next, own); related.appendChild(button); };
                if (self) addRelated('Back to My Workspace', 'self-service');
                if (kind === 'payroll' && form.manage) { addRelated('Salary Setup', 'compensation', false); addRelated('Payroll Settings', 'payroll-rules', false); }
                if (['payroll-rules', 'compensation'].includes(kind)) addRelated('Back to Payroll Runs', 'payroll', false);
                if (kind === 'documents' && form.manage) addRelated('Joining & Leaving', 'checklists', false);
                if (kind === 'checklists') addRelated('Back to Documents', 'documents', false);
                if (!self && kind === 'attendance' && form.manage) addRelated('Expense Claims', 'expenses', false);
                if (kind === 'documents') { ['all', 'due', 'expired'].forEach(filter => { const button = document.createElement('button'); button.className = 'btn'; button.textContent = filter === 'all' ? 'All documents' : filter === 'due' ? 'Due within 30 days' : 'Expired'; button.onclick = () => this.render(host, kind, self, 1, filter); related.appendChild(button); }); }
                const reload = () => this.render(host, kind, self, page, expiry, filter);
                if (kind === 'payroll' && form.manage) { const template = document.createElement('a'); template.className = 'btn'; template.textContent = 'Preview Payslip Template'; template.href = this.api.base + '/hr-workflows/payslip-template'; template.target = '_blank'; template.rel = 'noopener'; related.appendChild(template); const button = document.createElement('button'); button.className = 'btn'; button.textContent = 'Manual Payroll'; button.onclick = () => this.create('payroll', form, reload); related.appendChild(button); }
                host.querySelector('[data-create]')?.addEventListener('click', () => kind === 'payroll' ? this.automatic(form, reload) : this.create(kind, form, reload));
                host.querySelectorAll('[data-view]').forEach(button => { button.onclick = () => this.view(data.rows.find(row => row.id === Number(button.dataset.view)), reload); });
                host.querySelectorAll('[data-delete]').forEach(button => { button.onclick = () => this.deleteSalary(data.rows.find(row => row.id === Number(button.dataset.delete)), reload); });
                host.querySelector('[data-prev]').onclick = () => this.render(host, kind, self, page - 1, expiry, filter);
                host.querySelector('[data-next]').onclick = () => this.render(host, kind, self, page + 1, expiry, filter);
                host.querySelector('[data-refresh]').onclick = reload;
            } catch (error) { host.innerHTML = '<p class="notice" role="alert">' + esc(error.message) + '</p>'; }
        }
        deleteSalary(row, reload) {
            const modal = this.modal('Delete Salary Setup');
            modal.content.innerHTML = '<p>Delete salary setup <strong>#' + row.id + '</strong> for <strong>' + esc(row.employee) + '</strong>?</p><p class="muted">This version will be removed from Salary Setup and future payroll calculations. The staff profile stays unchanged and an audit record is retained.</p><p class="notice hidden" data-error role="alert"></p><div class="modal-actions"><button class="btn" data-cancel>Cancel</button><button class="btn danger" data-confirm>Delete Salary Setup</button></div>';
            modal.content.querySelector('[data-cancel]').onclick = modal.close;
            modal.content.querySelector('[data-confirm]').onclick = async () => {
                if (modal.busy) return;
                modal.busy = true; modal.content.inert = true;
                try {
                    await this.api.request('hr-workflows/compensation/' + row.id, 'DELETE', { revision: row.revision });
                    modal.busy = false; modal.close(); await reload();
                } catch (error) {
                    const notice = modal.content.querySelector('[data-error]');
                    notice.textContent = error.message; notice.classList.remove('hidden');
                } finally { modal.busy = false; modal.content.inert = false; }
            };
        }
        modal(title) {
            if (!title.startsWith('Delete ')) return NorthwestHrUI.page(title);
            const origin = document.activeElement, app = document.querySelector('.app');
            const host = document.createElement('div'); host.className = 'modal-backdrop hr-backdrop';
            host.innerHTML = '<section class="modal hr-modal hr-surface finance-surface finance-dialog hr-editor-dialog" role="dialog" aria-modal="true" aria-labelledby="workflowTitle"><div class="heading"><h2 id="workflowTitle">' + esc(title) + '</h2><button class="btn" data-close>Close</button></div><div class="hr-content"></div></section>';
            document.body.appendChild(host); app.inert = true; document.body.classList.add('modal-open');
            const state = { busy: false, host, content: host.querySelector('.hr-content'), close: () => { if (state.busy) return; host.remove(); app.inert = false; document.body.classList.remove('modal-open'); document.removeEventListener('keydown', keys); if (origin?.isConnected) origin.focus(); } };
            const keys = event => { if (event.key === 'Escape') { event.preventDefault(); state.close(); } if (event.key === 'Tab') { const nodes = [...host.querySelectorAll('button,input,select,textarea,a[href]')].filter(n => !n.disabled && n.getClientRects().length); if (!nodes.length) return; if (event.shiftKey && document.activeElement === nodes[0]) { event.preventDefault(); nodes.at(-1).focus(); } else if (!event.shiftKey && document.activeElement === nodes.at(-1)) { event.preventDefault(); nodes[0].focus(); } } };
            document.addEventListener('keydown', keys); host.querySelector('[data-close]').onclick = state.close; host.querySelector('[data-close]').focus(); return state;
        }
        componentRows(host, initial, manual = false) {
            const draw = rows => {
                host.innerHTML = '<div data-lines>' + rows.map((row, index) => '<fieldset class="hr-section" data-component><legend>Component ' + (index + 1) + '</legend><label class="field">Title<input class="input" data-label value="' + esc(row.label) + '" required maxlength="100" ' + (manual ? 'readonly' : '') + '></label>' + (manual ? '<input type="hidden" data-category value="' + esc(row.category) + '"><input type="hidden" data-method value="manual">' : '<div class="formgrid"><label class="field">Category<select class="input" data-category>' + ['earning', 'deduction', 'employer'].map(value => '<option ' + (value === row.category ? 'selected' : '') + '>' + value + '</option>').join('') + '</select></label><label class="field">Calculation<select class="input" data-method>' + ['manual', 'fixed', 'percent_base'].map(value => '<option ' + (value === row.method ? 'selected' : '') + '>' + value + '</option>').join('') + '</select></label></div>') + '<label class="field">' + (manual ? 'Verified amount' : 'Amount / percentage (manual starts at zero)') + '<input class="input" type="number" min="0" max="1000000" step="0.01" data-value required value="' + esc(row.value || '0.00') + '"></label>' + (!manual ? '<button type="button" class="btn" data-remove>Remove Component</button>' : '') + '</fieldset>').join('') + '</div>' + (!manual ? '<button type="button" class="btn" data-add>Add Component</button>' : '');
                host.querySelectorAll('[data-remove]').forEach((button, index) => { button.onclick = () => { const values = collect(); values.splice(index, 1); draw(values); }; });
                host.querySelector('[data-add]')?.addEventListener('click', () => { const values = collect(); if (values.length < 50) draw([...values, { label: '', category: 'earning', method: 'fixed', value: '0.00' }]); });
            };
            const collect = () => [...host.querySelectorAll('[data-component]')].map(row => ({ label: row.querySelector('[data-label]').value, category: row.querySelector('[data-category]').value, method: row.querySelector('[data-method]').value, value: row.querySelector('[data-value]').value }));
            draw(initial); return collect;
        }
        create(kind, schema, reload) {
            const modal = this.modal('New ' + (titles[kind] || kind));
            const defaults = { ...schema.defaults, timezone: Intl.DateTimeFormat().resolvedOptions().timeZone || schema.defaults.timezone };
            modal.content.innerHTML = '<form><div class="formgrid">' + schema.fields.map(field => (['components', 'allowances'].includes(field.type) ? '<div class="field">' : '<label class="field">') + esc(label(field.label)) + (field.required ? ' *' : '') + (field.type === 'allowances' ? '<div data-allowances></div>' : field.type === 'components' ? '<div data-components></div>' : field.type === 'checklist' ? '<textarea class="input" name="' + field.key + '" rows="6" placeholder="One item per line" required></textarea>' : field.type === 'choice' ? '<select class="input" name="' + field.key + '" required><option value="">Choose…</option>' + Object.entries(field.choices).map(([value, text]) => '<option value="' + esc(value) + '">' + esc(text) + '</option>').join('') + '</select>' : field.type === 'select' ? '<select class="input" name="' + field.key + '" ' + (field.required ? 'required' : '') + '></select>' : field.type === 'checkbox' ? '<input type="checkbox" name="' + field.key + '" required>' : '<input class="input" name="' + field.key + '" type="' + field.type + '" ' + (field.required ? 'required' : '') + (field.type === 'number' ? ' min="0" max="1000000" step="0.0001"' : ' maxlength="1000"') + ' value="' + esc(defaults[field.key] ?? '') + '">') + (['components', 'allowances'].includes(field.type) ? '</div>' : '</label>')).join('') + '</div>'
                + (kind === 'compensation' ? '<p class="notice">Peninsular Malaysia / Labuan · ordinary full-time monthly employment · MYR · verified 2026 rule pack. Confirm all wage classifications, tax declarations and opening YTD balances before saving.</p>' : '')
                + (['documents', 'expenses'].includes(kind) ? '<label class="field">' + (kind === 'expenses' ? 'Receipt' : 'Document') + ' *<input class="input" name="attachment" type="file" accept=".pdf,.png,.jpg,.jpeg,.docx" required><span class="muted">Private attachment, up to 10 MB.</span></label>' : '')
                + (['payroll', 'payroll-rules'].includes(kind) ? '<p class="notice">Malaysia defaults include configurable EPF, SOCSO, EIS, PCB and employer contributions. Manual components require verified employee-specific amounts. Fixed and percent_base rules are your company calculations, not automatic statutory schedules.</p><p><a href="https://www.kwsp.gov.my/en/epf-act-1991-third-schedule" target="_blank" rel="noopener">EPF schedules</a> · <a href="https://www.perkeso.gov.my/en/our-services/employer-employee/contribution-calculator.html" target="_blank" rel="noopener">PERKESO calculator</a> · <a href="https://www.hasil.gov.my/majikan/jadual-pcb-dan-spesifikasi-data/" target="_blank" rel="noopener">HASiL PCB specification</a></p>' : '')
                + '<p class="notice hidden" data-error role="alert"></p><div class="modal-actions"><button class="btn" type="button" data-cancel>Cancel</button><button class="btn primary" type="submit">' + (kind === 'payroll' ? 'Save Draft' : kind === 'compensation' ? 'Save Salary Setup' : 'Save Record') + '</button></div></form>';
            const form = modal.content.querySelector('form');
            NorthwestHrUI.groupForm(form,kind,schema.fields);
            let components = () => [];
            const allowances = modal.content.querySelector('[data-allowances]') ? this.allowanceRows(modal.content.querySelector('[data-allowances]')) : () => [];
            if (modal.content.querySelector('[data-components]')) components = this.componentRows(modal.content.querySelector('[data-components]'), defaults.components || [], kind === 'payroll');
            const options = key => {
                const selected = form.elements[key].value || defaults[key];
                const rows = (schema.lookups[key] || []).filter(row => key === 'company_id' || !row.company_id || String(row.company_id) === form.elements.company_id.value);
                form.elements[key].innerHTML = '<option value="">Choose…</option>' + rows.map(row => '<option value="' + row.id + '" ' + (String(row.id) === String(selected) ? 'selected' : '') + '>' + esc(row.name) + '</option>').join('');
                if (rows.length === 1 && !form.elements[key].value) form.elements[key].value = rows[0].id;
            };
            options('company_id'); schema.fields.filter(field => field.type === 'select' && field.key !== 'company_id').forEach(field => options(field.key));
            const ruleChanged = () => { if (kind !== 'payroll') return; const rule = schema.lookups.rules_id.find(row => String(row.id) === form.elements.rules_id.value); components = this.componentRows(modal.content.querySelector('[data-components]'), (rule?.components || []).filter(row => row.method === 'manual'), true); };
            form.elements.company_id.onchange = () => { schema.fields.filter(field => field.type === 'select' && field.key !== 'company_id').forEach(field => { form.elements[field.key].value = ''; options(field.key); }); ruleChanged(); };
            if (form.elements.rules_id) { form.elements.rules_id.onchange = ruleChanged; ruleChanged(); }
            modal.content.querySelector('[data-cancel]').onclick = modal.close;
            let attempt = null;
            form.onsubmit = async event => {
                event.preventDefault(); if (modal.busy || !form.reportValidity()) return;
                const values = Object.fromEntries(schema.fields.map(field => [field.key, field.type === 'allowances' ? allowances() : field.type === 'components' ? components() : field.type === 'checklist' ? form.elements[field.key].value.split('\n').map(v => v.trim()).filter(Boolean) : field.type === 'checkbox' ? form.elements[field.key].checked : field.type === 'select' ? Number(form.elements[field.key].value) : form.elements[field.key].value || null]));
                const file = form.elements.attachment?.files[0];
                const signature = JSON.stringify([values, file?.name, file?.size, file?.lastModified]);
                if (!attempt || attempt.signature !== signature) attempt = { signature, key: crypto.randomUUID() };
                modal.busy = true; form.inert = true;
                try {
                    if (file) {
                        const body = new FormData(); body.append('request_id', attempt.key);
                        for (const [key, value] of Object.entries(values)) if (value !== null) body.append('values[' + key + ']', String(value));
                        body.append('attachment', file);
                        const response = await this.api.transport(this.api.base + '/hr-workflows/' + kind, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': this.api.csrf }, body });
                        const data = await response.json().catch(() => ({}));
                        if (!response.ok) throw Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'Unable to upload. Retry unchanged values.');
                    } else await this.api.request('hr-workflows/' + kind, 'POST', { request_id: attempt.key, values });
                    modal.busy = false; modal.close(); await reload();
                } catch (error) { const notice = modal.content.querySelector('[data-error]'); notice.textContent = error.message; notice.classList.remove('hidden'); }
                finally { modal.busy = false; form.inert = false; }
            };
        }
        allowanceRows(host) {
            const collect = () => [...host.querySelectorAll('[data-allowance]')].map(row => ({ label: row.querySelector('[data-label]').value, amount: row.querySelector('[data-amount]').value, classification: row.querySelector('[data-classification]').value, ...Object.fromEntries(['prorate', 'epf', 'socso', 'eis', 'taxable'].map(flag => [flag, row.querySelector('[data-' + flag + ']').checked])) }));
            const draw = rows => {
                host.innerHTML = rows.map((row, index) => '<fieldset class="hr-section" data-allowance><legend>Allowance ' + (index + 1) + '</legend><label class="field">Title<input class="input" data-label required maxlength="100" value="' + esc(row.label) + '"></label><label class="field">Monthly amount (MYR)<input class="input" data-amount required type="number" min="0" max="1000000" step="0.01" value="' + esc(row.amount) + '"></label>' + ['prorate', 'epf', 'socso', 'eis', 'taxable'].map(flag => '<label class="field hr-check">' + esc(label(flag)) + '<input type="checkbox" data-' + flag + ' ' + (row[flag] ? 'checked' : '') + '></label>').join('') + '<label class="field">Verified wage / tax classification reference<input class="input" data-classification required maxlength="500" value="' + esc(row.classification) + '"></label><button class="btn" type="button" data-remove>Remove Allowance</button></fieldset>').join('') + '<button class="btn" type="button" data-add-allowance>Add Allowance</button>';
                host.querySelector('[data-add-allowance]').onclick = () => { const rows = collect(); if (rows.length < 30) draw([...rows, { label: '', amount: '0.00', classification: '', prorate: true, epf: true, socso: true, eis: true, taxable: true }]); };
                host.querySelectorAll('[data-remove]').forEach((button, index) => { button.onclick = () => { const rows = collect(); rows.splice(index, 1); draw(rows); }; });
            }; draw([]); return collect;
        }
        calculationSummary(data) {
            const a = data.automatic, money = value => (value / 100).toFixed(2) + ' MYR';
            return '<section class="notice"><h3>Automatic calculation</h3><p>Monthly basic: ' + esc(a.profile_snapshot.monthly_base) + ' MYR · Gross for period: ' + money(data.gross_minor) + '</p><p>Eligible days: ' + a.eligible_days + ' / ' + a.calendar_days + ' calendar days · Approved unpaid days: ' + a.unpaid_days + '</p><p>Deductions: ' + money(data.deductions_minor) + ' · Employer contributions: ' + money(data.employer_minor) + '</p><strong>Net pay: ' + money(data.net_minor) + '</strong><p>Rules: ' + esc(a.rule_version) + ' · Compensation #' + a.profile_id + '</p><details><summary>Statutory calculation details</summary><p>EPF wages: ' + money(a.epf_wages_minor) + ' · SOCSO wages: ' + money(a.socso_wages_minor) + ' · EIS wages: ' + money(a.eis_wages_minor) + '</p><p>Taxable remuneration: ' + money(a.taxable_minor) + ' · Annual chargeable income estimate: ' + money(a.pcb_trace.chargeable) + '</p><p>Prior YTD remuneration: ' + money(a.ytd.taxable) + ' · Prior YTD EPF: ' + money(a.ytd.epf) + ' · Prior YTD PCB: ' + money(a.ytd.pcb) + '</p><p>Calendar-day proration: monthly amount × eligible days ÷ calendar days in wage month. Each pay component is rounded to sen.</p><p>EPF, SOCSO and EIS use their applicable wage bands and eligibility. Standard resident PCB uses accumulated income, EPF relief, family/TP1 deductions and prior tax; non-resident PCB uses the applicable standard rate. Supported ordinary remuneration only; special cases require review.</p></details></section>';
        }
        automatic(schema, reload) {
            const modal = this.modal('Calculate Payroll');
            modal.content.innerHTML = '<form><div class="formgrid">' + ['company_id', 'employee_id'].map(key => '<label class="field">' + (key === 'company_id' ? 'Company' : 'Employee') + ' *<select class="input" name="' + key + '" required></select></label>').join('') + ['period_from', 'period_to', 'pay_date'].map(key => '<label class="field">' + esc(label(key)) + ' *<input class="input" name="' + key + '" type="date" required></label>').join('') + '</div><p class="muted">Salary, recurring allowances and statutory details come from the latest effective saved compensation profile. This supports ordinary monthly remuneration; special cases stop for review.</p><div data-preview></div><p data-error role="alert" class="notice hidden"></p><div class="modal-actions"><button class="btn" type="button" data-cancel>Cancel</button><button class="btn" type="button" data-calculate>Calculate Preview</button><button class="btn primary" type="submit" disabled>Save Payroll Draft</button></div></form>';
            NorthwestHrUI.groupForm(modal.content.querySelector('form'),'payroll',[{key:'company_id'},{key:'employee_id'},{key:'period_from'},{key:'period_to'},{key:'pay_date'}]);
            const form = modal.content.querySelector('form'), save = form.querySelector('[type=submit]'), preview = form.querySelector('[data-preview]'), notice = form.querySelector('[data-error]');
            let calculation = null, attempt = null;
            const companies = schema.lookups.company_id;
            form.elements.company_id.innerHTML = companies.map(row => '<option value="' + row.id + '">' + esc(row.name) + '</option>').join('');
            const employees = () => { form.elements.employee_id.innerHTML = '<option value="">Choose employee…</option>' + schema.lookups.employee_id.filter(row => String(row.company_id) === form.elements.company_id.value).map(row => '<option value="' + row.id + '">' + esc(row.name) + '</option>').join(''); };
            employees(); form.elements.company_id.onchange = employees;
            const collect = () => ({ company_id: Number(form.elements.company_id.value), employee_id: Number(form.elements.employee_id.value), period_from: form.elements.period_from.value, period_to: form.elements.period_to.value, pay_date: form.elements.pay_date.value });
            form.oninput = () => { calculation = null; save.disabled = true; preview.innerHTML = ''; };
            form.onchange = form.oninput;
            modal.content.querySelector('[data-cancel]').onclick = modal.close;
            form.querySelector('[data-calculate]').onclick = async () => {
                if (modal.busy || !form.reportValidity()) return;
                modal.busy = true; form.inert = true; notice.classList.add('hidden');
                try { calculation = await this.api.request('hr-workflows/automatic/preview', 'POST', collect()); preview.innerHTML = this.calculationSummary(calculation) + '<table><thead><tr><th>Component</th><th>Category</th><th>Amount (MYR)</th></tr></thead><tbody>' + calculation.lines.map(line => '<tr><td>' + esc(line.label) + '</td><td>' + esc(line.category) + '</td><td>' + (line.amount_minor / 100).toFixed(2) + '</td></tr>').join('') + '</tbody></table>'; save.disabled = false; }
                catch (error) { notice.textContent = error.message; notice.classList.remove('hidden'); calculation = null; save.disabled = true; }
                finally { modal.busy = false; form.inert = false; }
            };
            form.onsubmit = async event => {
                event.preventDefault(); if (modal.busy || !calculation) return;
                const values = { ...collect(), calculation_hash: calculation.calculation_hash }, signature = JSON.stringify(values);
                if (!attempt || attempt.signature !== signature) attempt = { signature, key: crypto.randomUUID() };
                modal.busy = true; form.inert = true;
                try { await this.api.request('hr-workflows/automatic', 'POST', { ...values, request_id: attempt.key }); modal.busy = false; modal.close(); await reload(); }
                catch (error) { notice.textContent = error.message; notice.classList.remove('hidden'); }
                finally { modal.busy = false; form.inert = false; }
            };
        }
        async employeeCompensation(id) {
            try {
                const [schema, rows] = await Promise.all([this.api.request('hr-workflows/compensation/form?employee_id=' + id), this.api.request('hr-workflows/compensation?employee_id=' + id)]);
                schema.defaults = {...schema.defaults,employee_id:id,company_id:schema.lookups.employee_id.find(employee=>employee.id==id)?.company_id ?? schema.defaults.company_id};
                const modal = this.modal('Salary Setup');
                modal.content.innerHTML = '<p>Monthly salary and recurring allowances are versioned. Payroll uses the latest saved version effective for its selected period; no profile approval is required.</p><button class="btn primary" data-new>New Salary Version</button><ul>' + rows.rows.map(row => '<li>' + esc(row.values.title + ' · ' + row.values.effective_from + ' – ' + row.values.effective_to + ' · ' + row.state + ' · MYR ' + (row.values.monthly_gross_minor / 100).toFixed(2) + ' monthly gross') + '<button class="btn" data-view="' + row.id + '">View Salary Details</button></li>').join('') + '</ul>';
                modal.content.querySelector('[data-new]').onclick = () => { modal.close(); this.create('compensation', schema, async () => this.employeeCompensation(id)); };
                modal.content.querySelectorAll('[data-view]').forEach(button => { button.onclick = () => { modal.close(); this.view(rows.rows.find(row => row.id === Number(button.dataset.view)), async () => this.employeeCompensation(id)); }; });
            } catch (error) { const modal = this.modal('Salary Setup'); modal.content.innerHTML = '<p class="notice" role="alert">' + esc(error.message) + '</p>'; }
        }
        view(row, reload) {
            const modal = this.modal(titles[row.kind] + ' #' + row.id);
            const hidden = ['company_id', 'employee_id', 'project_id', 'rules_id', 'components', 'rules_snapshot', 'file_sha256', 'precision', 'completed', 'lines', 'automatic', 'calculation_hash', 'allowances'];
            const format = (key, value) => key.endsWith('_minor') ? (value / 10 ** row.values.precision).toFixed(row.values.precision) + ' ' + row.values.currency : typeof value === 'boolean' ? (value ? 'Yes' : 'No') : Array.isArray(value) ? value.map(esc).join(', ') : esc(value);
            modal.content.innerHTML = '<p class="notice">' + esc(row.employee || row.values.title || '') + ' · ' + NorthwestHrUI.status(row.state) + (row.expiry_status ? ' · ' + esc(row.expiry_status) : '') + '</p><dl class="hr-detail">' + Object.entries(row.values).filter(([key, value]) => !hidden.includes(key) && key !== 'items' && value !== null).map(([key, value]) => '<dt>' + esc(label(key)) + '</dt><dd>' + format(key, value) + '</dd>').join('') + '</dl>'
                + (row.values.lines ? '<table><thead><tr><th>Component</th><th>Category</th><th>Amount</th></tr></thead><tbody>' + row.values.lines.map(line => '<tr><td>' + esc(line.label) + '</td><td>' + esc(line.category) + '</td><td>' + format('amount_minor', line.amount_minor) + '</td></tr>').join('') + '</tbody></table>' : '')
                + (row.values.automatic ? this.calculationSummary(row.values) : '')
                + (row.values.allowances ? '<h3>Recurring allowances</h3><ul>' + row.values.allowances.map(item => '<li>' + esc(item.label + ' · MYR ' + item.amount + ' · ' + item.classification) + '</li>').join('') + '</ul>' : '')
                + (row.kind === 'payroll-rules' ? '<ul>' + row.values.components.map(component => '<li>' + esc(component.label + ' · ' + component.category + ' · ' + component.method + ' · ' + component.value) + '</li>').join('') + '</ul>' : '')
                + (row.kind === 'checklists' ? '<ol>' + row.values.items.map((item, index) => '<li>' + (row.values.completed.includes(index) ? '✓ ' : '○ ') + esc(item) + '</li>').join('') + '</ol><label class="field">Checklist item<select class="input" data-item>' + row.values.items.map((item, index) => '<option value="' + index + '">' + esc(item) + '</option>').join('') + '</select></label>' : '')
                + (row.has_file ? '<p><a class="btn" href="' + esc(this.api.base + '/hr-workflows/' + row.kind + '/' + row.id + '/download') + '">Download Private Attachment</a></p>' : '')
                + (row.kind === 'payroll' && row.state === 'approved' ? '<p><a class="btn" target="_blank" rel="noopener" href="' + esc(this.api.base + '/hr-workflows/payslip/' + row.id) + '">Open / Print Payslip</a></p>' : '')
                + (row.actions.length ? '<label class="field">Reason for Action<textarea class="input" maxlength="1000" data-reason></textarea></label>' : '')
                + '<p class="notice hidden" data-error role="alert"></p><div class="modal-actions"><button class="btn" data-done>Close</button>' + (row.can_delete ? '<button class="btn danger" data-delete-detail>Delete Salary Setup</button>' : '') + row.actions.map(action => '<button class="btn primary" data-action="' + action + '">' + esc(label(action)) + '</button>').join('') + '</div>';
            modal.content.querySelector('[data-done]').onclick = modal.close;
            modal.content.querySelector('[data-delete-detail]')?.addEventListener('click', () => { modal.close(); this.deleteSalary(row, reload); });
            modal.content.querySelectorAll('[data-action]').forEach(button => { button.onclick = async () => {
                if (modal.busy) return;
                const reason = modal.content.querySelector('[data-reason]').value.trim(), notice = modal.content.querySelector('[data-error]');
                if (!reason) { notice.textContent = 'Enter a reason for this action.'; notice.classList.remove('hidden'); return; }
                modal.busy = true; modal.content.inert = true;
                try { await this.api.request('hr-workflows/' + row.kind + '/' + row.id + '/action', 'POST', { action: button.dataset.action, reason, revision: row.revision, ...(row.kind === 'checklists' ? { item: Number(modal.content.querySelector('[data-item]').value) } : {}) }); modal.busy = false; modal.close(); await reload(); }
                catch (error) { notice.textContent = error.message; notice.classList.remove('hidden'); }
                finally { modal.busy = false; modal.content.inert = false; }
            }; });
        }
        async selfService(host) {
            try {
                const data = await this.api.request('hr-workflows/self-service');
                host.innerHTML = '<h2>My Workspace</h2><p class="muted">Only your linked employee records are shown here.</p><dl class="hr-detail">' + Object.entries(data.profile).filter(([, value]) => value).map(([key, value]) => '<dt>' + esc(label(key)) + '</dt><dd>' + esc(value) + '</dd>').join('') + '</dl><button class="btn" data-profile>Edit My Contacts</button><div class="actions">' + ['attendance', 'documents', 'expenses', 'payroll'].map(kind => '<button class="btn" data-own="' + kind + '">My ' + esc(titles[kind]) + '</button>').join('') + '</div><h3>My Leave Balances</h3><p class="muted">Approved allocations valid today, less reserved and approved requests within their coverage. Balances are conservative; accrual adjustments are maintained by HR.</p>' + (!data.leave_enabled ? '<p>Time-off module is not available.</p>' : '<div class="tablewrap"><table><thead><tr><th>Leave Type</th><th>Approved allocation</th><th>Reserved / approved</th><th>Remaining</th></tr></thead><tbody>' + data.balances.map(row => '<tr><td>' + esc(row.name) + '</td><td>' + esc(row.requires_allocation ? row.approved_allocation : 'Allocation not required') + '</td><td>' + esc(row.reserved_including_approved) + '</td><td>' + esc(row.requires_allocation ? row.remaining : 'Not capped by allocation') + '</td></tr>').join('') + '</tbody></table></div><button class="btn primary" data-leave>Request Time Off</button><h3>My Recent Requests</h3><ul>' + data.requests.map(row => '<li>' + esc(row.type + ' · ' + row.from + ' – ' + row.to + ' · ' + row.days + ' days · ' + row.state) + '</li>').join('') + '</ul>');
                host.querySelector('[data-profile]').onclick = () => this.profile(data, () => this.selfService(host));
                host.querySelectorAll('[data-own]').forEach(button => { button.onclick = () => this.render(host, button.dataset.own, true); });
                host.querySelector('[data-leave]')?.addEventListener('click', () => this.selfLeave(data, () => this.selfService(host)));
            } catch (error) { host.innerHTML = '<p class="notice" role="alert">' + esc(error.message) + '</p>'; }
        }
        profile(data, reload) {
            const modal = this.modal('My Contact Details');
            const keys = ['private_email', 'private_phone', 'emergency_contact', 'emergency_phone'];
            modal.content.innerHTML = '<form>' + keys.map(key => '<label class="field">' + esc(label(key)) + '<input class="input" name="' + key + '" type="' + (key.includes('email') ? 'email' : 'text') + '" maxlength="255" value="' + esc(data.profile[key]) + '"></label>').join('') + '<p class="notice hidden" role="alert" data-error></p><div class="modal-actions"><button type="button" class="btn" data-cancel>Cancel</button><button type="submit" class="btn primary">Save Contacts</button></div></form>';
            const form = modal.content.querySelector('form'); modal.content.querySelector('[data-cancel]').onclick = modal.close;
            form.onsubmit = async event => { event.preventDefault(); if (modal.busy || !form.reportValidity()) return; modal.busy = true; form.inert = true; try { await this.api.request('hr-workflows/self-service/profile', 'PUT', { revision: data.revision, values: Object.fromEntries(keys.map(key => [key, form.elements[key].value || null])) }); modal.busy = false; modal.close(); await reload(); } catch (error) { const notice = modal.content.querySelector('[data-error]'); notice.textContent = error.message; notice.classList.remove('hidden'); } finally { modal.busy = false; form.inert = false; } };
        }
        selfLeave(data, reload) {
            const modal = this.modal('My leave request');
            modal.content.innerHTML = '<form><label class="field">Leave Type<select class="input" name="holiday_status_id" required>' + data.leave_types.map(type => '<option value="' + type.id + '">' + esc(type.name) + '</option>').join('') + '</select></label><div class="formgrid"><label class="field">From<input class="input" name="request_date_from" type="date" required></label><label class="field">To<input class="input" name="request_date_to" type="date" required></label></div><label class="field">Half Day<input name="request_unit_half" type="checkbox"></label><label class="field">Period<select class="input" name="request_date_from_period"><option value="morning">Morning</option><option value="afternoon">Afternoon</option></select></label><label class="field">Description<input class="input" name="private_name" maxlength="255"></label><p class="notice hidden" data-error role="alert"></p><div class="modal-actions"><button class="btn" type="button" data-cancel>Cancel</button><button class="btn primary" type="submit">Submit Request</button></div></form>';
            const form = modal.content.querySelector('form'); modal.content.querySelector('[data-cancel]').onclick = modal.close; let attempt;
            form.onsubmit = async event => { event.preventDefault(); if (modal.busy || !form.reportValidity()) return; const values = Object.fromEntries(new FormData(form)); values.holiday_status_id = Number(values.holiday_status_id); values.request_unit_half = form.elements.request_unit_half.checked; const signature = JSON.stringify(values); if (!attempt || attempt.signature !== signature) attempt = { signature, key: crypto.randomUUID() }; modal.busy = true; form.inert = true; try { await this.api.request('hr-workflows/self-service/leave', 'POST', { values, request_id: attempt.key }); modal.busy = false; modal.close(); await reload(); } catch (error) { const notice = modal.content.querySelector('[data-error]'); notice.textContent = error.message; notice.classList.remove('hidden'); } finally { modal.busy = false; form.inert = false; } };
        }
    }
    root.NorthwestHrWorkflows = HrWorkflows;
})(globalThis);
