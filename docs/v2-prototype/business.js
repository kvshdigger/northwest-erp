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
        static indexUrl(area,kind) {
            if(kind==='invoices')return '/admin/v2/invoices';
            if(kind==='cashbook')return '/admin/v2/finance/cashbook';
            if(['bills','purchase-orders','quotations','items','work-orders','payments','vendor-payments','vendors'].includes(kind))return '/admin/v2/finance/'+kind;
            if(['employees','departments','leave','expenses','attendance','payroll','compensation','documents','checklists','payroll-rules'].includes(kind))return '/admin/v2/people/'+kind;
            return null;
        }
        async open(module) {
            const host = document.getElementById(module + 'Workspace');
            if (this.states[module]) return;
            host.innerHTML = '<p class="module-message" role="status">Loading your workspace…</p>';
            try {
                const catalog = await this.api.request('modules/' + module);
                if(module==='finance') { const people=await this.api.request('modules/people'); const claims=people.sections.find(s=>s.key==='expenses'); if(claims)catalog.sections.push(claims); }
                this.states[module] = { catalog, section: (module === 'finance' && catalog.sections.some(item => item.key === 'work-orders' && item.state === 'available') ? 'work-orders' : catalog.sections.find(item => item.state === 'available')?.key) || catalog.sections[0].key, page: 1, search: '', sequence: 0 };
                const requested=new URLSearchParams(location.search);
                if(requested.get('module')===module && catalog.sections.some(s=>s.key===requested.get('section'))) this.states[module].section=requested.get('section');
                this.render(module);
                await this.load(module);
            } catch (error) { host.innerHTML = '<p class="notice" role="alert">' + escape(error.message) + '</p><button class="btn" data-retry>Try again</button>'; host.querySelector('[data-retry]').onclick = () => this.open(module); }
        }
        render(module) {
            const state = this.states[module], host = document.getElementById(module + 'Workspace');
            const { catalog } = state;
            host.classList.add('finance-surface', 'workspace-surface');
            if (module === 'people') host.classList.add('hr-surface');
            host.innerHTML = '<section class="panel workspace-panel"><div class="module-records"></div></section>';
            this.renderSidebar(module);
        }
        renderSidebar(module) {
            const groups = {
                finance: [['Projects & Purchasing',['work-orders','purchase-orders','bills','vendors']],['Sales & Receivables',['quotations','invoices']],['Cash & Expenses',['cashbook','expenses']],['Catalog & Settings',['items','configuration']]],
                people: [['People',['employees','departments','documents','checklists']],['Time & Claims',['attendance','leave','expenses']],['Salary & Payroll',['compensation','payroll','payroll-rules']],['Personal',['self-service']]]
            };
            for (const area of ['finance','people']) {
                const parent = document.querySelector('.sidebar .nav[data-page="'+area+'"]');
                if (!parent) continue;
                let menu = document.getElementById(area+'Submenu');
                if (!menu) { menu = document.createElement('div'); menu.id=area+'Submenu'; menu.className='workspace-submenu'; parent.after(menu); }
                const selected = this.states[area]?.section;
                menu.hidden=area!==module;
                menu.innerHTML=groups[area].map(([name,keys])=>'<p>'+escape(name)+'</p>'+keys.map(key=>{
                    const copy=area==='finance' ? NorthwestFinanceUI.sections[key] : NorthwestHrUI.sections[key];
                    const title=key==='expenses'?'Expense Claims':copy?.title||key;
                    const href=BusinessModules.indexUrl(area,key)||'/admin/v2/project-progress?module='+area+'&section='+key;
                    return '<a data-workspace-area="'+area+'" data-workspace-section="'+key+'" href="'+href+'" '+(area===module&&key===selected?'aria-current="page"':'')+'>'+escape(title)+'</a>';
                }).join('')).join('');
                menu.querySelectorAll('a[data-workspace-section]').forEach(link=>link.onclick=event=>{
                    if(event.ctrlKey||event.metaKey||event.shiftKey||BusinessModules.indexUrl(link.dataset.workspaceArea,link.dataset.workspaceSection))return;
                    event.preventDefault();document.dispatchEvent(new CustomEvent('workspace:section',{detail:{area:link.dataset.workspaceArea,section:link.dataset.workspaceSection}}));
                });
            }
        }
        async load(module) {
            const state = this.states[module], sequence = ++state.sequence;
            const target=BusinessModules.indexUrl(module,state.section);
            if(target && !new URLSearchParams(location.search).has('record') && !new URLSearchParams(location.search).has('invoice')){location.assign(target);return;}
            if(new URLSearchParams(location.search).has('record'))return;
            const original = state.catalog.sections.find(item => item.key === state.section);
            const item = module === 'people' ? {...original,...NorthwestHrUI.sections[state.section]} : original;
            const host = document.querySelector('#' + module + 'Workspace .module-records');
            if (item.state !== 'available') {
                host.innerHTML = '<h2>' + escape(item.title) + '</h2><p class="muted">' + escape(item.description) + '</p><div class="module-empty"><h3>' + (item.state === 'restricted' ? 'Access required' : 'Module not installed') + '</h3><p>' + (item.state === 'restricted' ? 'Ask your ERP administrator for the appropriate role. Project membership does not grant access to finance or employee records.' : 'An administrator must install this ERP module in the configured environment before records can be shown.') + '</p></div>';
                return;
            }
            if (state.section === 'expenses') { await this.operations.render(host, 'expenses'); return; }
            if (module === 'finance' && state.section === 'invoices' && !new URLSearchParams(location.search).has('invoice')) { location.assign('/admin/v2/invoices'); return; }
            if (module === 'finance' && state.section === 'vendors') {
                await this.finance.vendors(host); return;
            }
            if (module === 'finance' && state.section === 'work-orders') { await this.workOrders.render(host); return; }
            if (module === 'finance') { await this.finance.render(host, state.section); return; }
            if (item.workflow) { await this.operations.render(host, state.section); return; }
            const indexUrl = safeLink(item.url), createUrl = safeLink(item.create_url);
            host.innerHTML = '<div class="heading"><div><h2>' + escape(item.title) + '</h2><p class="muted">' + escape(item.description) + '</p></div><div class="actions">' + (indexUrl ? '<a class="btn" href="' + escape(indexUrl) + '">Manage in ERP</a>' : '') + (item.native && item.can_create ? '<button class="btn primary" data-native-create>' + (state.section === 'employees' ? 'Add Staff Member' : state.section === 'leave' ? 'Request Time Off' : 'Add Department') + '</button>' : createUrl ? '<a class="btn primary" href="' + escape(createUrl) + '">Create record</a>' : '') + '</div></div>'
                + '<form class="module-search"><label class="field">Search ' + escape(item.title.toLowerCase()) + '<input class="input" name="search" maxlength="120" value="' + escape(state.search) + '" placeholder="Search reference or name"></label><button class="btn" type="submit">Search</button><button class="btn" type="button" data-refresh>Refresh</button></form><div class="module-results" role="status">Loading records…</div>';
            if(module==='people' && state.section==='employees') {
                host.querySelector('.heading').insertAdjacentHTML('afterend','<div class="workspace-tabs" role="tablist" aria-label="Staff status">'+[['all','Default'],['active','Active'],['inactive','Archived']].map(([key,label])=>'<button role="tab" aria-selected="'+((state.filter||'all')===key)+'" data-staff-status="'+key+'">'+label+'</button>').join('')+'</div>');
                host.querySelectorAll('[data-staff-status]').forEach(b=>b.onclick=()=>{state.filter=b.dataset.staffStatus;state.page=1;this.load(module);});
            }
            host.querySelector('[data-native-create]')?.addEventListener('click', () => this.hr.open(state.section));
            const form = host.querySelector('form');
            form.onsubmit = event => { event.preventDefault(); state.search = form.elements.search.value.trim(); state.page = 1; this.load(module); };
            host.querySelector('[data-refresh]').onclick = () => this.load(module);
            const results = host.querySelector('.module-results');
            try {
                const data = await this.api.request('modules/' + module + '/' + state.section + '?page=' + state.page + '&search=' + encodeURIComponent(state.search)+'&state='+encodeURIComponent(state.filter||'all'));
                if (sequence !== state.sequence) return;
                results.removeAttribute('role');
                if(module==='people' && state.section==='employees') {
                    results.innerHTML='<div class="employee-card-grid">'+data.rows.map(row=>'<article class="employee-card"><h3>'+escape(row.cells[0])+'</h3><p>'+escape(row.cells[1])+'</p><p>'+escape(row.cells[3])+'</p><div class="employee-card-footer">'+NorthwestHrUI.status(row.cells[5])+'<button class="link" data-employee="'+row.id+'">View Profile</button></div></article>').join('')+'</div>'+(!data.rows.length?'<div class="module-empty">No matching staff members.</div>':'')+'<div class="module-pagination"><button class="btn" data-prev '+(data.page<=1?'disabled':'')+'>Previous</button><span>Page '+data.page+'</span><button class="btn" data-next '+(!data.has_next?'disabled':'')+'>Next</button></div>';
                    results.querySelectorAll('[data-employee]').forEach(b=>b.onclick=()=>this.hr.open('employees',Number(b.dataset.employee)));
                    results.querySelector('[data-prev]').onclick=()=>{state.page--;this.load(module);};results.querySelector('[data-next]').onclick=()=>{state.page++;this.load(module);};return;
                }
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
