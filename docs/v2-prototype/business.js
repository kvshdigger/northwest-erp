(function (root) {
    'use strict';
    const escape = value => String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
    const safeLink = value => {
        if (!value) return null;
        const url = new URL(value, location.href);
        return url.origin === location.origin && ['http:', 'https:'].includes(url.protocol) ? url.href : null;
    };
    class BusinessModules {
        constructor(api) { this.api = api; this.states = {}; this.operations = new NorthwestHrWorkflows(api,kind=>{const state=this.states.people;if(state&&state.catalog.sections.some(item=>item.key===kind)){state.section=kind;state.page=1;state.search='';this.render('people');this.load('people');}}); this.finance = new NorthwestNativeFinance(api); this.workOrders = new NorthwestWorkOrders(api); this.hr = new NorthwestNativeHr(api, async kind => { if (this.states.people) { this.states.people.section = kind; this.render('people'); await this.load('people'); } }); }
        async open(module) {
            const host = document.getElementById(module + 'Workspace');
            if (this.states[module]) return;
            host.innerHTML = '<p class="module-message" role="status">Loading your workspace…</p>';
            try {
                const catalog = await this.api.request('modules/' + module);
                this.states[module] = { catalog, section: (module === 'finance' && catalog.sections.some(item => item.key === 'work-orders' && item.state === 'available') ? 'work-orders' : catalog.sections.find(item => item.state === 'available')?.key) || catalog.sections[0].key, page: 1, search: '', sequence: 0 };
                this.render(module);
                await this.load(module);
            } catch (error) { host.innerHTML = '<p class="notice" role="alert">' + escape(error.message) + '</p><button class="btn" data-retry>Try again</button>'; host.querySelector('[data-retry]').onclick = () => this.open(module); }
        }
        render(module) {
            const state = this.states[module], host = document.getElementById(module + 'Workspace');
            const { catalog } = state;
            if (module === 'finance') {
                host.classList.add('finance-surface');
                const groups = [
                    {title:'Projects & Purchasing',keys:['work-orders','purchase-orders','bills','vendors']},
                    {title:'Sales & Receivables',keys:['quotations','invoices','payments']},
                    {title:'Catalog & Settings',keys:['items','configuration']}
                ];
                const title = item => NorthwestFinanceUI.sections[item.key]?.title || item.title;
                const sections = catalog.sections.filter(item => item.key !== 'company-profile');
                host.innerHTML = '<nav class="finance-navigation" aria-label="Finance sections">' + groups.map(group => '<div class="finance-nav-group"><p>' + group.title + '</p>' + group.keys.map(key => sections.find(item=>item.key===key)).filter(Boolean).map(item=>'<button class="btn '+(item.key===state.section?'primary':'')+'" data-section="'+item.key+'" aria-pressed="'+(item.key===state.section)+'">'+escape(title(item))+'</button>').join('') + '</div>').join('') + '</nav><label class="field finance-mobile-navigation">Finance Section<select class="input" data-finance-section>' + sections.map(item=>'<option value="'+item.key+'" '+(item.key===state.section?'selected':'')+'>'+escape(title(item))+'</option>').join('') + '</select></label><section class="panel finance-workspace-panel"><div class="module-records"></div></section>';
                host.querySelector('[data-finance-section]').onchange = event => { state.section = event.target.value; state.page=1; state.search=''; this.render(module); this.load(module); };
            } else {
                host.classList.add('hr-surface','finance-surface');
                const groups=[{title:'People',keys:['employees','departments','documents','checklists']},{title:'Time & Claims',keys:['attendance','leave','expenses']},{title:'Salary & Payroll',keys:['compensation','payroll','payroll-rules']},{title:'Personal',keys:['self-service']}];
                const title=item=>NorthwestHrUI.sections[item.key]?.title||item.title;
                host.innerHTML='<nav class="hr-navigation" aria-label="HR sections">'+groups.map(group=>'<div class="hr-nav-group"><p>'+group.title+'</p>'+group.keys.map(key=>catalog.sections.find(item=>item.key===key)).filter(Boolean).map(item=>'<button class="btn '+(item.key===state.section?'primary':'')+'" data-section="'+item.key+'" aria-pressed="'+(item.key===state.section)+'">'+escape(title(item))+'</button>').join('')+'</div>').join('')+'</nav><label class="field hr-mobile-navigation">HR Section<select class="input" data-hr-section>'+groups.flatMap(group=>group.keys).map(key=>catalog.sections.find(item=>item.key===key)).filter(Boolean).map(item=>'<option value="'+item.key+'" '+(item.key===state.section?'selected':'')+'>'+escape(title(item))+'</option>').join('')+'</select></label><section class="panel hr-workspace-panel"><div class="module-records"></div></section>';
                host.querySelector('[data-hr-section]').onchange=event=>{state.section=event.target.value;state.page=1;state.search='';this.render(module);this.load(module);};
            }
            host.querySelectorAll('[data-section]').forEach(button => { button.onclick = () => { state.section = button.dataset.section; state.page = 1; state.search = ''; this.render(module); this.load(module); }; });
        }
        async load(module) {
            const state = this.states[module], sequence = ++state.sequence;
            const original = state.catalog.sections.find(item => item.key === state.section);
            const item = module === 'people' ? {...original,...NorthwestHrUI.sections[state.section]} : original;
            const host = document.querySelector('#' + module + 'Workspace .module-records');
            if (item.state !== 'available') {
                host.innerHTML = '<h2>' + escape(item.title) + '</h2><p class="muted">' + escape(item.description) + '</p><div class="module-empty"><h3>' + (item.state === 'restricted' ? 'Access required' : 'Module not installed') + '</h3><p>' + (item.state === 'restricted' ? 'Ask your ERP administrator for the appropriate role. Project membership does not grant access to finance or employee records.' : 'An administrator must install this ERP module in the configured environment before records can be shown.') + '</p></div>';
                return;
            }
            if (module === 'finance' && state.section === 'invoices') { location.assign('/admin/v2/invoices'); return; }
            if (module === 'finance' && state.section === 'vendors') {
                await this.finance.vendors(host); return;
            }
            if (module === 'finance' && state.section === 'work-orders') { await this.workOrders.render(host); return; }
            if (module === 'finance') { await this.finance.render(host, state.section); return; }
            if (item.workflow) { await this.operations.render(host, state.section); return; }
            const indexUrl = safeLink(item.url), createUrl = safeLink(item.create_url);
            host.innerHTML = '<div class="heading"><div><h2>' + escape(item.title) + '</h2><p class="muted">' + escape(item.description) + '</p></div><div class="actions">' + (indexUrl ? '<a class="btn" href="' + escape(indexUrl) + '">Manage in ERP</a>' : '') + (item.native && item.can_create ? '<button class="btn primary" data-native-create>' + (state.section === 'employees' ? 'Add Staff Member' : state.section === 'leave' ? 'Request Time Off' : 'Add Department') + '</button>' : createUrl ? '<a class="btn primary" href="' + escape(createUrl) + '">Create record</a>' : '') + '</div></div>'
                + '<form class="module-search"><label class="field">Search ' + escape(item.title.toLowerCase()) + '<input class="input" name="search" maxlength="120" value="' + escape(state.search) + '" placeholder="Search reference or name"></label><button class="btn" type="submit">Search</button><button class="btn" type="button" data-refresh>Refresh</button></form><div class="module-results" role="status">Loading records…</div>';
            host.querySelector('[data-native-create]')?.addEventListener('click', () => this.hr.open(state.section));
            const form = host.querySelector('form');
            form.onsubmit = event => { event.preventDefault(); state.search = form.elements.search.value.trim(); state.page = 1; this.load(module); };
            host.querySelector('[data-refresh]').onclick = () => this.load(module);
            const results = host.querySelector('.module-results');
            try {
                const data = await this.api.request('modules/' + module + '/' + state.section + '?page=' + state.page + '&search=' + encodeURIComponent(state.search));
                if (sequence !== state.sequence) return;
                results.removeAttribute('role');
                results.innerHTML = data.rows.length ? '<div class="tablewrap business-table" tabindex="0" role="region" aria-label="' + escape(item.title) + '"><table><thead><tr>' + data.columns.map(column => '<th scope="col">' + escape(NorthwestHrUI.label(column)) + '</th>').join('') + '<th scope="col">Record</th></tr></thead><tbody>' + data.rows.map(row => '<tr>' + row.cells.map((cell,index) => '<td>' + (/status/i.test(data.columns[index]) ? NorthwestHrUI.status(cell) : escape(cell)) + '</td>').join('') + '<td>' + (row.native ? '<button class="link" data-native-id="' + row.id + '">View ' + (state.section === 'employees' ? 'Profile' : state.section === 'leave' ? 'Request' : 'Department') + '</button>' : safeLink(row.url) ? '<a class="link" href="' + escape(safeLink(row.url)) + '">Open record</a>' : '—') + '</td></tr>').join('') + '</tbody></table></div>' : '<div class="module-empty"><h3>No matching records</h3><p>There are no records visible to your account for this search. Use the ERP workflow to create or manage records when permitted.</p></div>';
                results.insertAdjacentHTML('beforeend', '<div class="module-pagination"><span>' + data.rows.length + ' records shown · Page ' + data.page + '</span><button class="btn" data-prev ' + (data.page <= 1 ? 'disabled' : '') + '>Previous</button><button class="btn" data-next ' + (!data.has_next ? 'disabled' : '') + '>Next</button></div><p class="foot">' + (module === 'finance' ? 'Amounts are shown in their original currencies. Open a record to review its accounting details and permitted actions.' : 'Work information only. Open a record for the details permitted by your HR role.') + '</p>');
                results.querySelectorAll('[data-native-id]').forEach(button => { button.onclick = () => this.hr.open(state.section, Number(button.dataset.nativeId)); });
                results.querySelector('[data-prev]').onclick = () => { state.page--; this.load(module); };
                results.querySelector('[data-next]').onclick = () => { state.page++; this.load(module); };
            } catch (error) { if (sequence === state.sequence) results.innerHTML = '<p class="notice" role="alert">' + escape(error.message) + '</p>'; }
        }
    }
    root.NorthwestBusinessModules = BusinessModules;
})(globalThis);
