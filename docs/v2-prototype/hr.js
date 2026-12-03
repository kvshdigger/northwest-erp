(function (root) {
    'use strict';
    const escape = value => String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
    const HrUI = {
        sections: {
            employees:{title:'Staff Directory',description:'Work contacts, roles and reporting lines. Salary details are managed separately in Salary Setup.'},
            departments:{title:'Departments',description:'Organise teams and assign department managers.'},
            leave:{title:'Time Off',description:'Manage staff leave requests and review their approval status.'},
            attendance:{title:'Attendance',description:'Record working hours, breaks and requested overtime.'},
            compensation:{title:'Salary Setup',description:'Set each staff member’s salary, allowances and payroll details. Access is restricted to authorised payroll users.'},
            payroll:{title:'Payroll Runs',description:'Calculate a pay period, review the draft and follow the approval workflow.'},
            'payroll-rules':{title:'Payroll Settings',description:'Maintain versioned payroll configurations for specialist or manual calculations.'},
            documents:{title:'Employment Documents',description:'Keep private employment files and track document expiry dates.'},
            checklists:{title:'Joining & Leaving',description:'Track onboarding and offboarding tasks for each staff member.'},
            expenses:{title:'Expense Claims',description:'Review staff expenses, receipts and approval decisions.'},
            'self-service':{title:'My Workspace',description:'Your own contacts, leave requests, expenses and approved payslips.'}
        },
        label(value) {
            const aliases={employee_id:'Staff Member',employee:'Staff Member',employee_number:'Staff Number',monthly_gross_minor:'Monthly Gross Salary',monthly_base:'Monthly Basic Salary',net_minor:'Net Pay',gross_minor:'Gross Pay',opening_taxable:'Opening Taxable Pay',opening_epf:'Opening EPF',opening_pcb:'Opening PCB',opening_zakat:'Opening Zakat',period_from:'Pay Period Start',period_to:'Pay Period End',pay_date:'Pay Date',private_email:'Personal Email',private_phone:'Personal Phone',emergency_contact:'Emergency Contact',emergency_phone:'Emergency Phone'};
            return aliases[value] || String(value??'').replaceAll('_',' ').replace(/\b[a-z]/g,c=>c.toUpperCase()).replace(/\b(And|Or|Of|For|To|From)\b/g,c=>c.toLowerCase());
        },
        status(value) {
            const key=String(value??'').toLowerCase();
            const names={submitted:'Awaiting Review',saved:'Saved',draft:'Draft',approved:'Approved',rejected:'Rejected',withdrawn:'Withdrawn',open:'In Progress',completed:'Completed',active:'Active',inactive:'Inactive',confirm:'Awaiting Approval',validate1:'First Approval',validate2:'Approved',refuse:'Refused'};
            const tone=['approved','completed','active','validate2'].includes(key)?'success':['rejected','withdrawn','inactive','refuse'].includes(key)?'danger':['submitted','confirm','validate1'].includes(key)?'warning':'neutral';
            return '<span class="finance-status finance-status--'+tone+'">'+escape(names[key]||HrUI.label(value))+'</span>';
        },
        groupFor(kind,key) {
            if (['company_id','employee_id','title','effective_from','effective_to','rules_id'].includes(key)) return 'Staff & Effective Dates';
            if(kind==='compensation') {
                if(['monthly_base','allowances'].includes(key))return 'Salary & Allowances';
                if(['employment_start','employment_end','date_of_birth','working_days'].includes(key))return 'Employment & Work Schedule';
                if(key.startsWith('opening_'))return 'Opening Year-to-Date Balances';
                if(key==='declaration')return 'Verification Reference';
                if(['tax_residency','tax_scheme','tax_category','disabled_person','disabled_spouse','child_relief','annual_tp1_relief','monthly_zakat'].includes(key))return 'Tax Details & Reliefs';
                return 'Statutory Registration & Eligibility';
            }
            if(kind==='attendance')return 'Time & Work Details';
            if(kind==='expenses')return 'Claim Details';
            if(kind==='documents')return 'Document Details';
            if(kind==='checklists')return 'Tasks & Due Date';
            if(kind==='payroll-rules')return 'Calculation Settings';
            return 'Pay Period & Amounts';
        },
        groupForm(form,kind,fields) {
            const grid=form.querySelector(':scope > .formgrid');
            if(!grid)return;
            const controls=[...grid.children];
            const groups=new Map();
            fields.forEach((field,index)=>{const name=HrUI.groupFor(kind,field.key);if(!groups.has(name))groups.set(name,[]);groups.get(name).push(controls[index]);});
            const order=['Staff & Effective Dates','Salary & Allowances','Employment & Work Schedule','Statutory Registration & Eligibility','Tax Details & Reliefs','Opening Year-to-Date Balances','Verification Reference'];
            for(const [name,nodes] of [...groups].sort((a,b)=>order.indexOf(a[0])-order.indexOf(b[0]))){
                const section=document.createElement('section');section.className='finance-card hr-form-section';
                const heading=document.createElement('header');heading.className='finance-card-heading';const title=document.createElement('h3');title.textContent=name;heading.appendChild(title);
                const body=document.createElement('div');body.className='finance-card-body formgrid';nodes.filter(Boolean).forEach(node=>body.appendChild(node));section.append(heading,body);grid.before(section);
            }
            grid.remove();
        }
    };
    root.NorthwestHrUI=HrUI;
    class NativeHrEditor {
        constructor(api, onSaved) { this.api = api; this.onSaved = onSaved; this.dialog = null; }
        async open(kind, id = null, edit = false) {
            if (this.dialog) return;
            const origin = document.activeElement;
            const host = document.createElement('div');
            host.className = 'modal-backdrop hr-backdrop';
            host.innerHTML = '<div class="modal hr-modal hr-surface finance-surface finance-dialog hr-editor-dialog" role="dialog" aria-modal="true" aria-labelledby="hrTitle"><div class="heading"><h2 id="hrTitle">Loading profile…</h2><button class="btn" data-close>Close</button></div><div class="hr-content" role="status">Loading…</div></div>';
            document.body.appendChild(host);
            this.dialog = host;
            const app = document.querySelector('.app');
            app.inert = true;
            document.body.classList.add('modal-open');
            let busy = false;
            const close = () => {
                if (busy) return;
                document.removeEventListener('keydown', keyboard);
                host.remove(); this.dialog = null;
                app.inert = false; document.body.classList.remove('modal-open');
                if (origin?.isConnected) origin.focus();
            };
            const keyboard = event => {
                if (event.key === 'Escape') { event.preventDefault(); close(); }
                if (event.key !== 'Tab') return;
                const controls = [...host.querySelectorAll('input, select, button, textarea, [tabindex="0"]')].filter(node => !node.disabled && node.getClientRects().length);
                const first = controls[0], last = controls.at(-1);
                if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
                else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
            };
            document.addEventListener('keydown', keyboard);
            host.querySelector('[data-close]').onclick = close;
            host.querySelector('[data-close]').focus();
            try {
                const [form, record] = await Promise.all([this.api.request('hr/' + kind + '/form'), id ? this.api.request('hr/' + kind + '/' + id) : Promise.resolve(null)]);
                if (this.dialog !== host) return;
                let editing = !id || edit;
                if (editing && (record ? !record.can_edit : !form.can_create)) throw Error('You do not have permission to edit this profile.');
                let revision = record?.revision;
                let values = record?.values || form.defaults;
                let attempt = null;
                const content = host.querySelector('.hr-content');
                content.removeAttribute('role');
                const render = () => {
                    host.querySelector('#hrTitle').textContent = (id ? editing ? 'Edit ' : 'View ' : 'New ') + (kind === 'employees' ? 'Staff Profile' : kind === 'leave' ? 'Time Off Request' : 'Department');
                    const groups = [...new Set(form.fields.map(field => field.group))];
                    content.innerHTML = (kind === 'leave' ? '<p class="notice">' + escape(record ? record.status + ' · ' + record.duration : 'Duration is calculated by the ERP on save. Weekends are excluded. Hourly leave, required documents and public-holiday duration options need the existing ERP workflow.') + '</p>' : '') + '<form class="hr-form"><div class="hr-summary muted">' + (kind === 'leave' ? 'Employee leave information. Decisions follow the configured approval stages.' : editing ? 'Changes are saved to the company employee records.' : 'Company employee information. Personal fields are available only through your existing HR permissions.') + '</div>'
                        + groups.map(group => '<fieldset class="hr-section"><legend>' + escape(HrUI.label(group)) + '</legend><div class="formgrid">' + form.fields.filter(field => field.group === group).map(field => {
                            const value = values[field.key] ?? '';
                            let control;
                            if (field.type === 'select') {
                                let options = form.lookups[field.options] || [];
                                if (field.key !== 'company_id') options = options.filter(option => (!option.company_id || String(option.company_id) === String(values.company_id)) && !(id && String(option.id) === String(id) && (field.options === 'employees' && kind === 'employees' || field.key === 'parent_id' && kind === 'departments')));
                                if (value !== '' && !options.some(option => String(option.id) === String(value))) options = [...options, { id: value, name: 'Unavailable selection (' + value + ')', disabled: true }];
                                control = '<select class="input" name="' + field.key + '" ' + (!editing || id && (field.key === 'company_id' || kind === 'leave' && field.key === 'employee_id') ? 'disabled' : '') + (field.required ? ' required' : '') + '>' + (!field.required ? '<option value="">None</option>' : '') + options.map(option => '<option value="' + escape(option.id) + '" ' + (String(option.id) === String(value) ? 'selected' : '') + (option.disabled ? ' disabled' : '') + '>' + escape(option.name) + '</option>').join('') + '</select>';
                            } else if (field.type === 'checkbox') control = '<input type="checkbox" name="' + field.key + '" ' + (value ? 'checked' : '') + (!editing ? ' disabled' : '') + '>';
                            else control = '<input class="input" name="' + field.key + '" type="' + field.type + '" maxlength="255" value="' + escape(value) + '" ' + (!editing ? 'readonly' : '') + (field.required ? ' required' : '') + '>';
                            return '<label class="field ' + (field.type === 'checkbox' ? 'hr-check' : '') + '">' + escape(HrUI.label(field.label)) + (field.required ? ' *' : '') + control + '</label>';
                        }).join('') + '</div></fieldset>').join('')
                        + (!editing && record?.actions?.length ? '<fieldset class="hr-section"><legend>Leave decision</legend><label class="field">Decision reason<textarea class="input" data-reason maxlength="1000"></textarea></label><div class="actions">' + record.actions.map(action => '<button type="button" class="btn" data-decision="' + action + '">' + (action === 'approve' ? 'Approve current stage' : 'Refuse request') + '</button>').join('') + '</div></fieldset>' : '')
                        + (!editing && record?.can_manage_compensation ? '<section class="hr-salary-link"><div><h3>Salary & Payroll</h3><p>Salary, allowances and payroll eligibility are managed separately from this staff profile.</p></div><button type="button" class="btn" data-compensation>Open Salary Setup</button></section>' : '')
                        + '<div class="notice hidden" data-error role="alert"></div><div class="modal-actions"><button class="btn" type="button" data-cancel>' + (editing ? 'Cancel' : 'Close') + '</button>' + (editing ? '<button class="btn primary" type="submit">Save ' + (kind === 'employees' ? 'Staff Profile' : kind === 'leave' ? 'Time Off Request' : 'Department') + '</button>' : record.can_edit ? '<button class="btn primary" type="button" data-edit>' + (kind === 'leave' ? 'Edit Request' : 'Edit Profile') + '</button>' : '') + '</div></form>';
                    const element = content.querySelector('form');
                    const collect = () => Object.fromEntries(form.fields.map(field => {
                        const input = element.elements[field.key];
                        return [field.key, field.type === 'checkbox' ? input.checked : field.type === 'select' && field.key.endsWith('_id') ? input.value ? Number(input.value) : null : input.value || null];
                    }));
                    content.querySelector('[data-cancel]').onclick = close;
                    content.querySelector('[data-compensation]')?.addEventListener('click', () => { close(); new NorthwestHrWorkflows(this.api).employeeCompensation(id); });
                    content.querySelectorAll('[data-decision]').forEach(button => button.onclick = async () => {
                        if (busy) return;
                        const reason = content.querySelector('[data-reason]').value.trim();
                        const notice = content.querySelector('[data-error]');
                        if (!reason) { notice.textContent = 'Enter a reason before deciding.'; notice.classList.remove('hidden'); return; }
                        busy = true; element.inert = true;
                        try {
                            await this.api.request('hr/leave/' + id + '/decision', 'POST', { action: button.dataset.decision, revision, reason });
                            busy = false; close(); await this.onSaved(kind);
                        } catch (error) { notice.textContent = error.message; notice.classList.remove('hidden'); }
                        finally { busy = false; element.inert = false; }
                    });
                    content.querySelector('[data-edit]')?.addEventListener('click', () => { editing = true; render(); });
                    element.elements.company_id.onchange = () => {
                        values = collect();
                        for (const field of form.fields) if (field.options && !['companies', 'genders', 'marital'].includes(field.options)) values[field.key] = null;
                        render();
                    };
                    element.onsubmit = async event => {
                        event.preventDefault();
                        if (!editing || busy || !element.reportValidity()) return;
                        const updated = collect();
                        const signature = JSON.stringify(updated);
                        if (!attempt || attempt.signature !== signature) attempt = { signature, key: crypto.randomUUID() };
                        const buttons = [...host.querySelectorAll('button')];
                        const states = buttons.map(button => button.disabled);
                        busy = true; buttons.forEach(button => { button.disabled = true; });
                        element.inert = true;
                        try {
                            await this.api.request('hr/' + kind + (id ? '/' + id : ''), id ? 'PUT' : 'POST', { values: updated, ...(id ? { revision } : { request_id: attempt.key }) });
                            busy = false;
                            close();
                            await this.onSaved(kind);
                        } catch (error) {
                            const notice = content.querySelector('[data-error]');
                            notice.textContent = error.message;
                            notice.classList.remove('hidden');
                        } finally {
                            busy = false;
                            element.inert = false;
                            buttons.forEach((button, index) => { button.disabled = states[index]; });
                        }
                    };
                };
                render();
            } catch (error) {
                if (this.dialog === host) host.querySelector('.hr-content').innerHTML = '<p class="notice" role="alert">' + escape(error.message) + '</p>';
            }
        }
    }
    root.NorthwestNativeHr = NativeHrEditor;
})(globalThis);
