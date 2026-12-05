(function (root) {
    'use strict';
    const esc = value => String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
    const FinanceUI = {
        sourceTerms(source, defaults) {
            return typeof source === 'string' && source.trim() ? source : (defaults ?? '');
        },
        sections: {
            'cashbook': {title:'Project Cashbook',singular:'Cashbook Entry',description:'Track project receipts, paid expenses and bank/cash balances.'},
            'quotations': {title:'Quotations',singular:'Quotation',description:'Prepare customer quotes and reuse their items in invoices or purchase orders.'},
            'purchase-orders': {title:'Purchase Orders',singular:'Purchase Order',description:'Manage supplier orders, draft purchases and confirmed commitments.'},
            'invoices': {title:'Customer Invoices',singular:'Customer Invoice',description:'Create invoices and track amounts billed to your customers.'},
            'bills': {title:'Vendor Bills',singular:'Vendor Bill',description:'Record supplier bills and review your company’s payables.'},
            'vendor-payments': {title:'Money Out',singular:'Outgoing Payment',description:'Record supplier payments from bank or cash journals. A draft does not mean money has been paid.'},
            'payments': {title:'Money In',singular:'Incoming Payment',description:'Record received payments and review customer payment history.'},
            'items': {title:'Items',singular:'Item',description:'Manage the items, units and prices used across your finance documents.'},
            'work-orders': {title:'Work Orders & Margins',singular:'Work Order'},
            'vendors': {title:'Vendors & Subcontractors',singular:'Vendor'},
            'configuration': {title:'Document Settings',singular:'Document Settings'}
        },
        label(value) {
            const aliases = {name:'Business Name',tax_id:'Tax Identification Number (TIN)',company_registry:'SSM / Registration Number',contact_person:'Contact Person',street1:'Address Line 1',street2:'Address Line 2',zip:'Postcode',display_name:'Display Name',registration_number:'Registration Number',tax_number:'Tax Number',email:'Email Address',phone:'Phone Number',mobile:'Mobile Number',po_terms:'Purchase Order Terms',invoice_terms:'Invoice Terms',bank_details:'Bank Details',footer:'Document Footer',reference:'Reference',account_type:'Account Type',company_id:'Company'};
            return aliases[value] || String(value ?? '').replaceAll('_',' ').replace(/\b[a-z]/g,c=>c.toUpperCase()).replace(/\b(And|Or|To|For|Of|The|From)\b/g,c=>c.toLowerCase());
        },
        status(value) {
            const key=String(value ?? '').toLowerCase();
            const names={draft:'Draft',purchase:'Confirmed',sale:'Confirmed',sent:'Sent',to_approve:'Awaiting Approval','to approve':'Awaiting Approval',approved:'Approved',posted:'Posted',paid:'Paid',partial:'Partially Paid',in_payment:'Payment in Progress',not_paid:'Unpaid',in_process:'In Process',canceled:'Cancelled',cancel:'Cancelled',cancelled:'Cancelled',rejected:'Rejected',pending:'Pending Review',invited:'Link Shared',link_requested:'New Link Requested',done:'Completed',superseded:'Superseded',rfq:'RFQ'};
            const tone=['purchase','sale','approved','posted','paid','done'].includes(key)?'success':['cancel','canceled','cancelled','rejected'].includes(key)?'danger':['in_process','pending','to_approve','to approve','partial','in_payment','link_requested'].includes(key)?'warning':'neutral';
            return '<span class="finance-status finance-status--'+tone+'">'+esc(names[key]||FinanceUI.label(value)||'—')+'</span>';
        },
        lineAmount(quantity,unitPrice,discount=0) {
            return Number(quantity || 0) * Number(unitPrice || 0) * (1 - Number(discount || 0) / 100);
        },
        money(value,currency='') {
            if (value === null || value === undefined || value === '') return '—';
            const number=Number(value);
            return Number.isFinite(number) ? (currency ? currency+' ' : '')+new Intl.NumberFormat('en-MY',{minimumFractionDigits:2,maximumFractionDigits:2}).format(number) : String(value ?? '—');
        },
        cell(column,value) {
            if (/^(status|state)$/i.test(column)) return FinanceUI.status(value);
            if (/amount|total|price|cost/i.test(column)) {
                const match=String(value ?? '').match(/^(-?\d+(?:\.\d+)?)\s+([A-Z]{3})$/);
                if(match)return '<span class="finance-money">'+esc(FinanceUI.money(match[1],match[2]))+'</span>';
            }
            if(/date/i.test(column)&&/^\d{4}-\d{2}-\d{2}$/.test(String(value)))return esc(new Intl.DateTimeFormat('en-GB',{day:'2-digit',month:'short',year:'numeric',timeZone:'UTC'}).format(new Date(value+'T00:00:00Z')));
            return esc(value || value === 0 ? value : '—');
        },
        card(title,description,content) { return '<section class="finance-card"><header class="finance-card-heading"><h3>'+esc(title)+'</h3>'+(description?'<p>'+esc(description)+'</p>':'')+'</header><div class="finance-card-body">'+content+'</div></section>'; }
    };
    root.NorthwestFinanceUI = FinanceUI;
    class NativeFinance {
        constructor(api) { this.api = api; this.modals = new NorthwestHrWorkflows(api); }
        dialog(title) {
            const modal = this.modals.modal(FinanceUI.label(title));
            modal.host.classList.add('finance-backdrop');
            modal.host.querySelector('.modal').classList.add('finance-surface','finance-dialog');
            return modal;
        }
        async render(host, kind, page = 1, search = '', filter = 'all') {
            if (kind === 'configuration' || kind === 'company-profile') return this.configuration(host, null, kind === 'company-profile');
            host.innerHTML = '<p role="status">Loading finance records…</p>';
            try {
                const [schema, data] = await Promise.all([this.api.request('finance/' + kind + '/form'), this.api.request('modules/finance/' + kind + '?page=' + page + '&search=' + encodeURIComponent(search) + '&state=' + encodeURIComponent(filter))]);
                if (!host.isConnected) return;
                const reload = () => this.render(host, kind, page, search, filter);
                const copy = FinanceUI.sections[kind];
                host.innerHTML = '<div class="heading finance-list-heading"><div><h2>' + esc(copy.title) + '</h2><p class="muted">' + esc(copy.description) + '</p></div>' + (schema.can_create ? '<button class="btn primary" data-create>Create ' + esc(copy.singular) + '</button>' : '') + '</div><form class="module-search"><label class="field">Search ' + esc(copy.title) + '<input class="input" name="search" maxlength="120" placeholder="Search by reference or item…" value="' + esc(search) + '"></label><button class="btn">Search</button><button class="btn" type="button" data-refresh>Refresh</button></form>' + (data.rows.length ? '<div class="tablewrap finance-record-table" tabindex="0" role="region" aria-label="' + esc(copy.title) + '"><table><thead><tr>' + data.columns.map(c => '<th scope="col">' + esc(FinanceUI.label(c)) + '</th>').join('') + '<th scope="col">Actions</th></tr></thead><tbody>' + data.rows.map(row => '<tr>' + row.cells.map((c,index) => '<td>' + FinanceUI.cell(data.columns[index],c) + '</td>').join('') + '<td><button class="link" data-view="' + row.id + '">View Details</button></td></tr>').join('') + '</tbody></table></div>' : '<div class="module-empty"><h3>' + (search ? 'No Matching Records' : 'No ' + esc(copy.title) + ' Yet') + '</h3><p>' + (search ? 'Try a different reference or clear your search to see all records.' : 'Use Create ' + esc(copy.singular) + ' to add your first record when you have access.') + '</p></div>') + '<div class="module-pagination"><span>' + data.rows.length + ' records shown · Page ' + data.page + '</span><button class="btn" data-prev ' + (page <= 1 ? 'disabled' : '') + '>Previous</button><button class="btn" data-next ' + (!data.has_next ? 'disabled' : '') + '>Next</button></div>';
                if(kind!=='items') {
                    const options=['payments','vendor-payments'].includes(kind)?[['all','Default'],['draft','Draft'],['in_process','In Process'],['paid','Paid'],['canceled','Cancelled']]:kind==='purchase-orders'?[['all','Default'],['draft','Draft'],['purchase','Confirmed'],['cancel','Cancelled']]:kind==='quotations'?[['all','Default'],['draft','Draft'],['sent','Sent'],['sale','Confirmed'],['cancel','Cancelled']]:[['all','Default'],['draft','Draft'],['posted','Posted'],['cancel','Cancelled']];
                    host.querySelector('.heading').insertAdjacentHTML('afterend','<div class="workspace-tabs" role="tablist" aria-label="Record status">'+options.map(([key,label])=>'<button role="tab" aria-selected="'+(key===filter)+'" data-status="'+key+'">'+label+'</button>').join('')+'</div>');
                    host.querySelectorAll('[data-status]').forEach(b=>b.onclick=()=>this.render(host,kind,1,search,b.dataset.status));
                }
                host.querySelector('[data-create]')?.addEventListener('click', () => this.open(kind, null, reload));
                host.querySelectorAll('[data-view]').forEach(b => b.onclick = () => this.open(kind, Number(b.dataset.view), reload));
                host.querySelector('form').onsubmit = e => { e.preventDefault(); this.render(host, kind, 1, host.querySelector('[name=search]').value.trim(), filter); };
                host.querySelector('[data-refresh]').onclick = reload;
                host.querySelector('[data-prev]').onclick = () => this.render(host, kind, page - 1, search, filter);
                host.querySelector('[data-next]').onclick = () => this.render(host, kind, page + 1, search, filter);
            } catch (error) { host.innerHTML = '<p class="notice" role="alert">' + esc(error.message) + '</p>'; }
        }
        select(key, label, options, selected, required = true) {
            return '<label class="field">' + esc(FinanceUI.label(label)) + (required ? ' *' : '') + '<select class="input" name="' + key + '" ' + (required ? 'required' : '') + '><option value="">Choose…</option>' + options.map(o => '<option value="' + esc(o.id) + '" ' + (String(o.id) === String(selected) ? 'selected' : '') + '>' + esc(o.name) + '</option>').join('') + '</select></label>';
        }
        input(key, label, value, type = 'text', required = false) {
            return '<label class="field">' + esc(FinanceUI.label(label)) + (required ? ' *' : '') + '<input class="input" name="' + key + '" type="' + type + '" value="' + esc(value) + '" ' + (required ? 'required' : '') + (type === 'number' ? ' min="0" step="0.01"' : '') + '></label>';
        }
        page(kind = 'purchase-orders') {
            const main = document.querySelector('main');
            const previous = [...main.children].map(node => [node, node.hidden]);
            previous.forEach(([node]) => { node.hidden = true; });
            const host = document.createElement('section'); host.className = 'po-editor-page finance-editor finance-surface';
            host.innerHTML = '<div class="heading finance-editor-heading"><div><p class="finance-eyebrow">Finance / ' + esc(FinanceUI.sections[kind]?.title || 'Documents') + '</p><h2>New ' + esc(FinanceUI.sections[kind]?.singular || 'Document') + '</h2></div><button class="btn" data-close>Back to ' + esc(FinanceUI.sections[kind]?.title || 'Finance') + '</button></div><div class="hr-content"></div>';
            main.appendChild(host);
            const state = {host, content:host.querySelector('.hr-content'), busy:false, close:() => { if (state.busy) return; host.remove(); if(new URLSearchParams(location.search).has('invoice')){location.assign('/admin/v2/invoices');return;} if(new URLSearchParams(location.search).has('record')){const params=new URLSearchParams(location.search);location.assign(NorthwestBusinessModules.indexUrl(params.get('module'),params.get('section')));return;} document.removeEventListener('workspace:navigate',state.close); previous.forEach(([node, hidden]) => { node.hidden = hidden; }); }};
            host.querySelector('[data-close]').onclick = state.close;
            document.addEventListener('workspace:navigate',state.close,{once:true});
            host.scrollIntoView(); return state;
        }
        async open(kind, id, reload, editing = !id, companyId = null, source = null) {
            if (kind === 'invoices' && id && !editing) { location.assign('/admin/v2/invoices/' + id); return; }
            const modal = this.page(kind);
            try {
                const row = id ? await this.api.request('finance/' + kind + '/' + id) : null;
                const schema = await this.api.request('finance/' + kind + '/form' + ((companyId || row?.values.company_id) ? '?company_id=' + (companyId || row.values.company_id) : '') + (kind === 'purchase-orders' && id ? '&order_id=' + id : ''));
                const title = FinanceUI.sections[kind].singular, values = row ? row.values : structuredClone(schema.defaults);
                if (source) { values.currency_id=source.values.currency_id; values.reference=source.name; values.terms=FinanceUI.sourceTerms(source.values.terms,schema.defaults.terms); if(kind==='invoices')values.partner_id=source.values.partner_id; values.lines=source.values.lines.map(l=>({...l,tax_ids:kind==='invoices'?l.tax_ids:[],account_id:null,unit_price:kind==='purchase-orders'?(schema.lookups.items.find(i=>i.id==l.item_id)?.cost??0):l.unit_price})); }
                modal.host.querySelector('h2').textContent = (row ? row.name : 'New ' + title);
                if (!editing) {
                    modal.content.innerHTML = (row.email_delivery ? '<p class="notice" role="status">'+esc(({sent:'PO email accepted by the mail service',pending:'PO email pending',sending:'PO email delivery in progress — do not resend',failed:'PO email was not acknowledged. Check with the recipient before retrying.',disabled:'PO confirmed. Automatic PO emails are disabled for this company.',not_configured:'PO confirmed. Email setup required before sending.',missing_recipient:'PO confirmed. Add an email to the supplier record, then retry.'})[row.email_delivery.status]||'Email status unavailable')+(row.email_delivery.recipient?' · '+esc(row.email_delivery.recipient):'')+'</p>' : '') + (row.work_order ? '<p class="notice">Source Work Order: ' + esc(row.work_order.reference) + ' · version ' + esc(row.work_order.versions.join(', ')) + '</p>' : '') + '<p>' + FinanceUI.status(row.state) + '</p><dl class="hr-detail"><dt>Company</dt><dd>' + esc(schema.lookups.companies.find(c => c.id == values.company_id)?.name) + '</dd><dt>Date</dt><dd>' + FinanceUI.cell('Date',values.date) + '</dd><dt>Reference</dt><dd>' + esc(values.reference || values.reference === 0 ? values.reference : '—') + '</dd>' + (kind === 'items' ? '<dt>Item</dt><dd>' + esc(values.name) + '</dd>' : '<dt>' + (['purchase-orders','bills','vendor-payments'].includes(kind) ? 'Vendor' : 'Customer') + '</dt><dd>' + esc(schema.lookups.partners.find(p => p.id == values.partner_id)?.name) + '</dd><dt>Total</dt><dd>' + esc(FinanceUI.money(row.total,row.currency)) + '</dd>') + '</dl>' + (values.lines?.some(l=>l.source_quotation)?'<p class="notice">Source Quotation: '+esc([...new Set(values.lines.map(l=>l.source_quotation).filter(Boolean))].join(', '))+'</p>':'') + (kind==='quotations'&&!row.can_edit?'<p class="notice">This quotation is linked to documents or already confirmed. Its original items are preserved.</p>':'') + (values.lines ? '<div class="tablewrap"><table><thead><tr><th>Item / Description</th><th>Quantity</th><th>Unit Price</th></tr></thead><tbody>' + values.lines.map(l => '<tr><td>' + esc(l.description) + '</td><td>' + esc(l.quantity) + '</td><td>' + esc(l.unit_price) + '</td></tr>').join('') + '</tbody></table></div>' : '') + (row.deposit?'<section class="invoice-deposit"><strong>Deposit ('+esc(row.deposit.percent)+'%)</strong><p>Deposit Requested: '+esc(FinanceUI.money(row.deposit.amount,row.currency))+'</p><p>Balance After Deposit: '+esc(FinanceUI.money(row.deposit.remaining,row.currency))+'</p></section>':'') + (row.cancellation?'<p class="notice">Cancellation Reason: '+esc(row.cancellation.reason)+'</p>':'') + '<p>' + esc(values.terms) + '</p><div class="actions">' + (row.can_edit ? '<button class="btn" data-edit>Edit ' + esc(title) + '</button>' : '') + (row.can_confirm ? '<button class="btn primary" data-confirm>' + (kind === 'purchase-orders' ? 'Review & Confirm PO' : ['payments','vendor-payments'].includes(kind) ? 'Review & Record Payment' : 'Review & Post') + '</button>' : '') + (row.can_cancel ? '<button class="btn" data-cancel-po>'+(kind==='invoices'?'Cancel Invoice':'Cancel Unconfirmed PO')+'</button>' : '') + (row.can_print ? '<a class="btn" target="_blank" rel="noopener" href="' + esc(this.api.base + '/finance/' + kind + '/' + id + '/print') + '">Open / Print Document</a>' : '') + '</div>' + (row.can_convert ? '<p class="muted">Reuse these items in a new draft. Invoice rates use quoted prices; PO rates start from item costs and can be edited.</p><div class="actions"><button class="btn primary" data-convert="invoices">Create Invoice from Quotation</button><button class="btn" data-convert="purchase-orders">Create PO from Quotation</button></div>' : '') + (row.linked_documents?.length ? '<h3>Linked Documents</h3><div class="actions">'+row.linked_documents.map(d=>'<button class="btn" data-linked-kind="'+esc(d.kind)+'" data-linked-id="'+d.id+'">'+esc(d.name)+'</button>').join('')+'</div>' : '') + (row.can_retry_email?'<button class="btn" data-retry-email>Retry PO Email</button>':'') + '<div data-decision></div>';
                    const toolbar=modal.content.querySelector(':scope > .actions');
                    if(toolbar) {toolbar.classList.add('workspace-record-actions');modal.host.querySelector('.heading').appendChild(toolbar);}
                    const general=modal.content.querySelector('dl');if(general)general.insertAdjacentHTML('beforebegin','<h3 class="workspace-section-title">General</h3>');
                    modal.content.querySelector('[data-retry-email]')?.addEventListener('click',async e=>{if(modal.busy)return;modal.busy=true;e.target.disabled=true;try{await this.api.request('finance/'+kind+'/'+id+'/email/retry','POST',{revision:row.revision});modal.busy=false;modal.close();this.open(kind,id,reload);}catch(error){modal.content.querySelector('[data-decision]').textContent=error.message;}finally{modal.busy=false;e.target.disabled=false;}});
                    modal.content.querySelectorAll('[data-convert]').forEach(b=>b.onclick=()=>{modal.close();this.open(b.dataset.convert,null,reload,true,values.company_id,row);});
                    modal.content.querySelectorAll('[data-linked-kind]').forEach(b=>b.onclick=()=>{modal.close();this.open(b.dataset.linkedKind,Number(b.dataset.linkedId),reload);});
                    modal.content.querySelector('[data-edit]')?.addEventListener('click', () => { modal.close(); this.open(kind, id, reload, true); });
                    modal.content.querySelector('[data-cancel-po]')?.addEventListener('click', () => {
                        const decision = modal.content.querySelector('[data-decision]');
                        decision.innerHTML = (kind==='invoices'?'<p class="notice">Cancel this unpaid posted invoice. Its original reference, items and cancellation reason remain in the audit record.</p><label class="field">Cancellation Reason<textarea class="input" data-cancel-reason required minlength="3" maxlength="1000" rows="3"></textarea></label>':'<p class="notice">Cancel this unconfirmed PO and release its Work Order quantity reservation.</p>')+'<button class="btn" data-final-cancel>Confirm Cancellation</button><p data-error role="alert"></p>';
                        decision.querySelector('button').onclick = async () => { if (modal.busy) return; const reason=decision.querySelector('[data-cancel-reason]');if(reason&&(!reason.reportValidity()||!reason.value.trim()))return;modal.busy = true; decision.querySelector('button').disabled = true; try { await this.api.request('finance/'+kind+'/'+id+'/cancel','POST',{revision:row.revision,...(reason?{reason:reason.value.trim()}:{})}); modal.busy=false; modal.close(); await reload(); this.open(kind,id,reload); } catch(e) { decision.querySelector('[data-error]').textContent=e.message; } finally { modal.busy=false; decision.querySelector('button').disabled=false; } };
                    });
                    modal.content.querySelector('[data-confirm]')?.addEventListener('click', () => {
                        const decision = modal.content.querySelector('[data-decision]');
                        decision.innerHTML = '<p class="notice">' + (kind === 'purchase-orders' ? 'Confirm this order using the purchasing approval and stock workflow. After final approval, its PDF will be emailed to the supplier address saved on their record.' : 'Post this record using the existing accounting engine. This records accounting entries; it does not transfer money or send email.') + '</p><button class="btn primary" data-final>Confirm ' + esc(title) + '</button><p data-error role="alert"></p>';
                        decision.querySelector('[data-final]').onclick = async () => { if (modal.busy) return; modal.busy = true; decision.querySelector('button').disabled = true; try { await this.api.request('finance/' + kind + '/' + id + '/confirm', 'POST', { revision: row.revision }); modal.busy = false; modal.close(); await reload(); this.open(kind, id, reload); } catch (e) { decision.querySelector('[data-error]').textContent = e.message; } finally { modal.busy = false; decision.querySelector('button').disabled = false; } };
                    });
                    return;
                }
                if (row && !row.can_edit || !row && !schema.can_create) throw Error('You do not have permission to edit this record.');
                const look = schema.lookups;
                let fields = this.select('company_id', 'Company', look.companies, values.company_id);
                if (kind === 'purchase-orders') fields += this.select('work_order_id', 'Source Work Order (Optional)', look.work_orders || [], values.work_order_id, false);
                if (kind === 'items') {
                    fields += this.input('name', 'Item name', values.name, 'text', true) + this.input('reference', 'Item reference', values.reference) + this.select('type', 'Item type', [{id:'goods',name:'Goods'},{id:'service',name:'Service'}], values.type) + this.input('price', 'Sale price', values.price ?? 0, 'number', true) + this.input('cost', 'Purchase cost', values.cost ?? 0, 'number', true) + this.select('category_id', 'Category', look.categories, values.category_id) + this.select('uom_id', 'Unit of measure', look.uoms, values.uom_id) + this.select('uom_po_id', 'Purchase unit of measure', look.uoms, values.uom_po_id) + this.input('description', 'Description', values.description) + ['enable_sales','enable_purchase'].map(k => '<label class="finance-check"><input type="checkbox" name="' + k + '" ' + (values[k] ? 'checked' : '') + '> ' + (k === 'enable_sales' ? 'Available for sales' : 'Available for purchasing') + '</label>').join('');
                } else {
                    fields += this.select('partner_id', kind === 'purchase-orders' ? 'Vendor / Subcontractor' : ['bills','vendor-payments'].includes(kind) ? 'Vendor / Payee' : 'Customer', look.partners, values.partner_id) + this.select('currency_id', 'Currency', look.currencies, values.currency_id) + this.input('date', kind === 'purchase-orders' ? 'Order date' : 'Document date', values.date, 'date', true) + this.input('reference', 'External reference', values.reference);
                    if (!['purchase-orders','quotations'].includes(kind)) fields += this.select('journal_id', 'Journal', look.journals, values.journal_id || (look.journals.length === 1 ? look.journals[0].id : ''));
                    if(kind==='invoices')fields+=this.select('project_id','Project',look.projects||[],values.project_id,false);
                    if (['payments','vendor-payments'].includes(kind)) fields += this.input('amount', kind === 'vendor-payments' ? 'Amount paid' : 'Amount received', values.amount, 'number', true) + this.select('payment_method_line_id', 'Payment method', look.methods, values.payment_method_line_id);
                    else fields += this.input('due_date', kind === 'purchase-orders' ? 'Expected arrival' : kind==='quotations'?'Valid until':'Due date', values.due_date, 'date') + '<label class="field">Terms and Conditions<textarea class="input" name="terms" rows="3">' + esc(values.terms) + '</textarea></label>';
                }
                modal.content.innerHTML = '<form><div class="formgrid">' + fields + '</div>' + (kind !== 'items' && !['payments','vendor-payments'].includes(kind) ? '<h3>Items</h3>' + (!look.items.length ? '<p class="notice">Create an item in the Items section before adding it to this document.</p>' : '') + '<div data-lines></div><button class="btn" type="button" data-add>Add Item</button><p class="muted">Totals and configured taxes are calculated by the ERP when the draft is saved.</p>' : '') + '<p class="notice hidden" data-error role="alert"></p><div class="modal-actions"><button class="btn" type="button" data-cancel>Cancel</button><button class="btn primary" type="submit">' + (kind === 'items' ? 'Save Item' : kind === 'purchase-orders' && row?.state === 'purchase' ? 'Save Confirmed PO' : 'Save Draft') + '</button></div></form>';
                if (kind !== 'purchase-orders') {
                    const editor = modal.content.querySelector('form');
                    const grid = editor.querySelector('.formgrid');
                    const general = document.createElement('section'); general.className = 'finance-card';
                    general.innerHTML = '<header class="finance-card-heading"><h3>' + (kind === 'items' ? 'Item Details' : 'General Details') + '</h3><p>Fields marked * are required.</p></header><div class="finance-card-body"></div>';
                    grid.before(general); general.querySelector('.finance-card-body').appendChild(grid);
                    const lines = editor.querySelector('[data-lines]');
                    if (lines) {
                        const card = document.createElement('section'); card.className = 'finance-card';
                        card.innerHTML = '<header class="finance-card-heading"><h3>Line Items</h3><p>Add items and review quantities, rates and taxes.</p></header><div class="finance-card-body"></div>';
                        const itemHeading = [...editor.children].find(node => node.tagName === 'H3');
                        if (itemHeading) {
                            itemHeading.before(card);
                            let node = itemHeading.nextElementSibling;
                            while (node && !node.matches('[data-error],.modal-actions')) { const next = node.nextElementSibling; card.querySelector('.finance-card-body').appendChild(node); node = next; }
                            itemHeading.remove();
                        }
                    }
                }
                if(source)modal.content.insertAdjacentHTML('afterbegin','<p class="notice">Source Quotation: '+esc(source.name)+'. Review '+(kind==='purchase-orders'?'the subcontractor, cost prices and Source Work Order':'the customer, journal and income accounts')+' before saving this draft.</p>');
                const form = modal.content.querySelector('form');
                form.elements.company_id.disabled = !!row;
                form.elements.company_id.onchange = () => { const company = Number(form.elements.company_id.value); if (!company) return; modal.close(); this.open(kind, null, reload, true, company,source&&company===Number(source.values.company_id)?source:null); };
                modal.content.querySelector('[data-cancel]').onclick = modal.close;
                let lineHost = modal.content.querySelector('[data-lines]');
                const tabularLines = ['purchase-orders','invoices'].includes(kind);
                const poColumns = kind === 'invoices' ? [{key:'item_id',label:'Item',required:true},{key:'description',label:'Description'},{key:'unit',label:'Unit'},{key:'quantity',label:'Quantity',required:true},{key:'unit_price',label:'Unit Price',required:true},{key:'discount',label:'Discount (%)'},{key:'account_id',label:'Income Account',required:true},{key:'tax_ids',label:'Taxes'},{key:'amount',label:'Amount',required:true}] : [{key:'work_order_line_key',label:'Work Order item'},{key:'item_id',label:'Item',required:true},{key:'unit',label:'Unit'},{key:'description',label:'Description'},{key:'expected_arrival',label:'Expected Arrival'},{key:'quantity',label:'Quantity',required:true},{key:'unit_price',label:'Unit Price',required:true},{key:'tax_ids',label:'Taxes'},{key:'discount',label:'Discount (%)'},{key:'amount',label:'Amount',required:true}];
                const defaultColumns = () => poColumns.filter(c=>!(kind==='invoices'?['discount']:['work_order_line_key','description','expected_arrival','discount']).includes(c.key)).map(c=>c.key);
                let visibleColumns = new Set(defaultColumns());
                const applyColumns = () => { if(!tabularLines)return; form.querySelectorAll('[data-po-column]').forEach(cell=>{cell.hidden=!visibleColumns.has(cell.dataset.poColumn);}); };
                if (tabularLines) {
                    lineHost.outerHTML = '<div class="po-table-tools"><button class="btn" type="button" data-columns>Columns</button></div><div class="tablewrap po-table invoice-lines-table" tabindex="0" role="region" aria-label="Document line items"><table><thead><tr>'+poColumns.map(c=>'<th scope="col" data-po-column="'+c.key+'">'+esc(c.label)+'</th>').join('')+'<th>Actions</th></tr></thead><tbody data-lines></tbody></table></div><p class="po-subtotal">Untaxed Amount: <strong data-po-subtotal>0.00</strong></p>';
                    lineHost=form.querySelector('[data-lines]');
                    form.querySelector('[data-columns]').onclick=()=>{const picker=this.dialog('Columns');picker.content.innerHTML=poColumns.map(c=>'<label class="po-column-choice"><input type="checkbox" value="'+c.key+'" '+(visibleColumns.has(c.key)?'checked ':'')+(c.required?'disabled':'')+'> '+esc(c.label)+'</label>').join('')+'<div class="actions"><button class="btn" data-reset>Reset</button><button class="btn primary" data-apply>Apply Columns</button></div>';picker.content.querySelector('[data-reset]').onclick=()=>picker.content.querySelectorAll('input').forEach(n=>{n.checked=defaultColumns().includes(n.value);});picker.content.querySelector('[data-apply]').onclick=()=>{visibleColumns=new Set([...picker.content.querySelectorAll('input:checked')].map(n=>n.value));applyColumns();picker.close();};};
                }
                const updateAmounts=()=>{if(!tabularLines)return;let total=0;lineHost.querySelectorAll('.finance-line').forEach(row=>{const get=k=>Number(row.querySelector('[name='+k+']')?.value||0);const amount=FinanceUI.lineAmount(get('quantity'),get('unit_price'),get('discount'));row.querySelector('[data-amount]').textContent=FinanceUI.money(amount);total+=amount;});const currency=look.currencies.find(c=>c.id==form.elements.currency_id.value)?.name||'';form.querySelector('[data-po-subtotal]').textContent=FinanceUI.money(total,currency);const totalOutput=form.querySelector('[data-po-total]');const depositOutput=form.querySelector('[data-deposit-amount]');if(depositOutput){const taxed=Boolean(lineHost.querySelectorAll('[name=tax_ids] option:checked').length);depositOutput.textContent=taxed?'Calculated on save':FinanceUI.money(total*Number(form.elements.deposit_percent.value||0)/100,currency);}if(totalOutput)totalOutput.textContent=lineHost.querySelectorAll('[name=tax_ids] option:checked').length?'Calculated on save':FinanceUI.money(total,currency);};
                const selectedWorkOrder = () => look.work_orders?.find(w => String(w.id) === form.elements.work_order_id?.value);
                const addLine = (line = {}) => {
                    const award = selectedWorkOrder();
                    if(kind==='purchase-orders')poColumns.find(c=>c.key==='work_order_line_key').required=!!award;
                    const node = document.createElement(tabularLines ? 'tr' : 'fieldset'); node.className = 'finance-line';
                    node.innerHTML = (line.quotation_line_id&&kind!=='quotations'?'<input type="hidden" name="quotation_line_id" value="'+esc(line.quotation_line_id)+'">':'') + '<legend>Item</legend><div class="formgrid">' + (award ? this.select('work_order_line_key', 'Work Order item / available quantity', award.lines.filter(l=>!line.quotation_line_id||String(l.item_id)===String(line.item_id)).map(l => ({id:l.key,name:l.description+' · '+l.route_name+' · available '+l.available+' '+l.unit})), line.work_order_line_key) : '') + this.select('item_id', 'Item', look.items, line.item_id) + this.input('description', 'Description', line.description, 'text', true) + this.input('quantity', 'Quantity (item base unit)', Number(line.quantity ?? 1), 'number', true) + this.input('unit_price', 'Unit price', Number(line.unit_price ?? 0), 'number', true) + this.input('discount', 'Discount (%)', Number(line.discount ?? 0), 'number') + (!['purchase-orders','quotations'].includes(kind) ? this.select('account_id', kind === 'invoices' ? 'Income Account' : 'Account', look.accounts, line.account_id) : '') + '<label class="field">Taxes<select class="input" name="tax_ids" multiple>' + look.taxes.map(t => '<option value="' + t.id + '" ' + ((line.tax_ids || []).includes(t.id) ? 'selected' : '') + '>' + esc(t.name) + '</option>').join('') + '</select></label></div><button class="btn" type="button" data-remove>Remove Item</button>';
                    if (tabularLines) {
                        const controls = [...node.querySelectorAll('.field')];
                        const cells = poColumns.map(column => {
                            const cell=document.createElement('td'); cell.dataset.poColumn=column.key;
                            if(column.key==='amount')cell.innerHTML='<output data-amount>0.00</output>';
                            else if(column.key==='unit')cell.innerHTML='<output data-unit></output>';
                            else if(column.key==='expected_arrival')cell.innerHTML=this.input('expected_arrival','Expected Arrival',line.expected_arrival||values.due_date,'date');
                            else { const label=controls.find(label=>label.querySelector('[name="'+column.key+'"]')); if(label)cell.appendChild(label); }
                            return cell;
                        });
                        const action=document.createElement('td'); action.appendChild(node.querySelector('[data-remove]')); action.querySelector('button').textContent='Remove'; action.querySelector('button').setAttribute('aria-label','Remove Item row');
                        const sourceInput=node.querySelector('[name=quotation_line_id]'); if(sourceInput)action.appendChild(sourceInput); node.replaceChildren(...cells,action);
                        node.querySelector('[name=tax_ids]').size=1;
                    }
                    lineHost.appendChild(node); if(tabularLines){const item=look.items.find(i=>i.id==line.item_id);node.querySelector('[data-unit]').textContent=look.uoms.find(u=>u.id==item?.uom_id)?.name||'—';}
                    node.querySelector('[name=item_id]').onchange = e => { const sourceInput=node.querySelector('[name=quotation_line_id]'); if(sourceInput)sourceInput.remove(); const item = look.items.find(i => i.id == e.target.value); if (!item) return; node.querySelector('[name=description]').value = item.name; if(tabularLines)node.querySelector('[data-unit]').textContent=look.uoms.find(u=>u.id==item.uom_id)?.name||'—'; node.querySelector('[name=unit_price]').value = ['purchase-orders','bills','vendor-payments'].includes(kind) ? (item.cost ?? 0) : (item.price ?? 0); };
                    if (award) {
                        const source = node.querySelector('[name=work_order_line_key]');
                        node.querySelector('[name=item_id]').disabled = true;
                        const choose = (fill) => { const l = award.lines.find(l => l.key === source.value); if (!l) return; node.querySelector('[name=item_id]').value = l.item_id; node.querySelector('[data-unit]').textContent=l.unit||'—'; node.querySelector('[name=quantity]').max = l.available; if (fill) { node.querySelector('[name=description]').value = l.description; node.querySelector('[name=unit_price]').value = Number(l.planned_subcon_rate).toFixed(2); } };
                        source.onchange = () => choose(true); choose(false); visibleColumns.add('work_order_line_key');
                    }
                    node.querySelector('[data-remove]').onclick = () => { node.remove(); updateAmounts(); };
                    node.addEventListener('input',updateAmounts); node.addEventListener('change',()=>queueMicrotask(updateAmounts)); applyColumns(); updateAmounts();
                };
                if (lineHost) { (values.lines?.length ? values.lines : [{}]).forEach(addLine); modal.content.querySelector('[data-add]').onclick = () => addLine(); }
                if (kind === 'purchase-orders') {
                    form.elements.work_order_id.disabled = !!values.work_order_id;
                    form.elements.work_order_id.onchange = () => { lineHost.replaceChildren(); const award = selectedWorkOrder(); if (award) form.elements.currency_id.value = award.currency_id; form.elements.currency_id.disabled = !!award; if(source)source.values.lines.forEach(l=>{const matches=award?.lines.filter(a=>String(a.item_id)===String(l.item_id))||[];addLine({...l,tax_ids:[],work_order_line_key:matches.length===1?matches[0].key:null,unit_price:matches.length===1?matches[0].planned_subcon_rate:(look.items.find(i=>i.id==l.item_id)?.cost??0)});});else addLine(); };
                    if (selectedWorkOrder()) { form.elements.currency_id.value = selectedWorkOrder().currency_id; form.elements.currency_id.disabled = true; }
                    form.insertAdjacentHTML('afterbegin','<p class="notice">For subcontract purchases, choose a Source Work Order under Additional Information. Its approved items and quantity limits apply; drafts reserve quantities. Leave it blank for general purchasing.</p>');
                }
                if (kind === 'purchase-orders') {
                    modal.host.classList.add('po-reference-page');
                    const getField = name => form.elements[name]?.closest('.field');
                    const general = document.createElement('section'); general.className='po-card';
                    general.innerHTML='<h3 class="po-card-title">Order Details</h3><div class="po-general-grid"><div data-left></div><div data-right></div></div>';
                    for(const name of ['partner_id','reference','currency_id'])general.querySelector('[data-left]').appendChild(getField(name));
                    for(const name of ['date','due_date'])general.querySelector('[data-right]').appendChild(getField(name));
                    const details=document.createElement('section');details.className='po-card po-details';
                    details.innerHTML='<nav class="po-detail-tabs" aria-label="Purchase order details"><button class="btn" type="button" data-po-tab="items" aria-selected="true">Items</button><button class="btn" type="button" data-po-tab="additional" aria-selected="false">Additional Information</button><button class="btn" type="button" data-po-tab="terms" aria-selected="false">Terms and Conditions</button></nav><div data-po-pane="items"></div><div data-po-pane="additional" hidden><div class="formgrid"></div></div><div data-po-pane="terms" hidden></div>';
                    const itemsPane=details.querySelector('[data-po-pane=items]');
                    for(const selector of ['.po-table-tools','.po-table','[data-add]','.po-subtotal']){const node=form.querySelector(selector);if(node)itemsPane.appendChild(node);}
                    itemsPane.querySelector('[data-add]').classList.add('po-add-item');
                    const totals=document.createElement('div');totals.className='po-totals';totals.appendChild(itemsPane.querySelector('.po-subtotal'));totals.insertAdjacentHTML('beforeend','<p>Total Amount <strong data-po-total></strong></p>');itemsPane.appendChild(totals);
                    const additional=details.querySelector('[data-po-pane=additional] .formgrid');
                    for(const name of ['company_id','work_order_id'])additional.appendChild(getField(name));
                    details.querySelector('[data-po-pane=terms]').appendChild(getField('terms'));
                    form.querySelector('.formgrid').remove();form.querySelector('h3')?.remove();
                    const status=document.createElement('div');status.className='po-status-bar';status.innerHTML=FinanceUI.status(row?.state||'draft');
                    form.prepend(status,general,details);
                    details.querySelectorAll('[data-po-tab]').forEach(button=>button.onclick=()=>{details.querySelectorAll('[data-po-tab]').forEach(b=>b.setAttribute('aria-selected',String(b===button)));details.querySelectorAll('[data-po-pane]').forEach(p=>p.hidden=p.dataset.poPane!==button.dataset.poTab);});
                    const submit=form.querySelector('[type=submit]');submit.textContent=row?.state==='purchase'?'Save Confirmed PO':'Save Draft';
                    if(!row)submit.insertAdjacentHTML('afterend','<button class="btn" type="submit" data-create-another>Save Draft &amp; Create Another</button>');
                    const actions=form.querySelector('.modal-actions');actions.appendChild(actions.querySelector('[data-cancel]'));
                    form.elements.currency_id.addEventListener('change',updateAmounts);
                    updateAmounts();
                    form.addEventListener('invalid',event=>{const pane=event.target.closest('[data-po-pane]');if(pane?.hidden)details.querySelector('[data-po-tab="'+pane.dataset.poPane+'"]').click();},true);
                }
                if (kind === 'invoices') {
                    modal.host.classList.add('invoice-editor-page');
                    const termsInput = form.elements.terms;
                    const terms = termsInput.closest('.field');
                    const termsCard = document.createElement('section'); termsCard.className='finance-card';
                    termsCard.innerHTML='<header class="finance-card-heading"><h3>Terms and Conditions</h3><p>Terms are saved with this invoice. Document Settings changes apply to new invoices.</p></header><div class="finance-card-body"></div>';
                    form.querySelector('[data-error]').before(termsCard);
                    termsCard.querySelector('.finance-card-body').appendChild(terms);
                    if (schema.defaults.terms?.trim()) {
                        const useDefaults = document.createElement('button');
                        useDefaults.type='button'; useDefaults.className='btn'; useDefaults.textContent='Use Company Terms';
                        const refreshTermsAction=()=>{useDefaults.disabled=Boolean(termsInput.value.trim());};
                        useDefaults.onclick=()=>{if(termsInput.value.trim())return;termsInput.value=schema.defaults.terms;refreshTermsAction();};
                        termsInput.addEventListener('input',refreshTermsAction);refreshTermsAction();
                        termsCard.querySelector('.finance-card-body').appendChild(useDefaults);
                    }

                    const subtotal = form.querySelector('.po-subtotal');
                    const totals = document.createElement('div'); totals.className='po-totals';
                    subtotal.before(totals); totals.appendChild(subtotal);
                    totals.before(form.querySelector('[data-add]'));
                    totals.insertAdjacentHTML('beforeend','<p>Total Amount <strong data-po-total></strong></p>');
                    const depositBox=document.createElement('section');depositBox.className='invoice-deposit';
                    depositBox.innerHTML='<label class="invoice-deposit-toggle"><input type="checkbox" data-deposit-toggle '+(values.deposit_percent?'checked':'')+'> <span>Deposit</span></label><div data-deposit-fields><label class="field">Deposit Percentage<div class="invoice-percent-input"><input class="input" type="number" name="deposit_percent" min="0.01" max="100" step="0.01" value="'+esc(values.deposit_percent||'')+'"><span>%</span></div></label><p>Deposit Requested <strong data-deposit-amount></strong></p><small>Based on the invoice total. Payment is recorded separately.</small></div>';
                    totals.appendChild(depositBox);
                    const depositToggle=depositBox.querySelector('[data-deposit-toggle]');
                    const syncDeposit=()=>{depositBox.querySelector('[data-deposit-fields]').hidden=!depositToggle.checked;form.elements.deposit_percent.disabled=!depositToggle.checked;form.elements.deposit_percent.required=depositToggle.checked;updateAmounts();};
                    depositToggle.addEventListener('change',syncDeposit);form.elements.deposit_percent.addEventListener('input',updateAmounts);syncDeposit();
                    const lineCard = lineHost.closest('.finance-card');
                    lineCard.querySelector('.finance-card-heading p').textContent='One row per item. Use Columns to show discounts or hide optional fields. Scroll horizontally to see all columns.';
                    form.elements.currency_id.addEventListener('change',updateAmounts);
                    form.addEventListener('invalid',event=>{const cell=event.target.closest('[data-po-column]');if(cell?.hidden){visibleColumns.add(cell.dataset.poColumn);applyColumns();}},true);
                    updateAmounts();
                }
                let attempt = null;
                form.onsubmit = async e => {
                    e.preventDefault(); if (modal.busy || !form.reportValidity()) return;
                    const data = Object.fromEntries([...form.elements].filter(n => n.name && !n.closest('.finance-line')).map(n => [n.name, n.type === 'checkbox' ? n.checked : n.value || null]));
                    if (kind === 'invoices') data.deposit_percent=form.querySelector('[data-deposit-toggle]').checked?form.elements.deposit_percent.value:null;
                    if (lineHost) data.lines = [...lineHost.children].map(node => Object.fromEntries([...node.querySelectorAll('[name]')].map(n => [n.name, n.multiple ? [...n.selectedOptions].map(o => Number(o.value)) : n.value || null])));
                    if (kind === 'purchase-orders' && selectedWorkOrder()) data.work_order_version_id = selectedWorkOrder().version_id;
                    const signature = JSON.stringify(data); if (!attempt || attempt.signature !== signature) attempt = {signature, key: crypto.randomUUID()};
                    modal.busy = true; form.inert = true;
                    try { const result = await this.api.request('finance/' + kind + (id ? '/' + id : ''), id ? 'PUT' : 'POST', { values: data, ...(id ? {revision:row.revision} : {request_id:attempt.key}) }); modal.busy = false; modal.close(); await reload(); this.open(kind, e.submitter?.hasAttribute('data-create-another') ? null : result.id, reload); }
                    catch (error) { const notice = form.querySelector('[data-error]'); notice.textContent = error.message; notice.classList.remove('hidden'); }
                    finally { modal.busy = false; form.inert = false; }
                };
            } catch (error) { modal.content.innerHTML = '<p class="notice" role="alert">' + esc(error.message) + '</p>'; }
        }
        async vendors(host,initialVendor=null,createVendor=false) {
            try {
                const data = await this.api.request('vendors');
                host.innerHTML = '<div class="heading"><div><h2>Vendors &amp; Subcontractors</h2><p class="muted">Manage your vendor directory, share registration links and review submissions.</p></div>'+(data.can_create ? '<button class="btn primary" data-new>Register on Their Behalf</button>' : '')+'</div><div class="tablewrap finance-record-table" tabindex="0" role="region" aria-label="Vendor Directory"><table><thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Actions</th></tr></thead><tbody>'+data.rows.map(v=>'<tr><td>'+esc(v.name)+'</td><td>'+esc(v.email)+'</td><td>'+esc(v.mobile||v.phone)+'</td><td><button class="btn" data-vendor="'+v.id+'">Open Profile</button></td></tr>').join('')+'</tbody></table></div>';
                host.insertAdjacentHTML('beforeend','<div class="finance-vendor-onboarding">' + FinanceUI.card('Invite a Vendor','Share a private registration link. It expires after 24 hours and accepts one submission.',this.select('invite_company','Your Company',data.companies,data.companies[0]?.id) + '<button class="btn primary" data-invite>Share Link</button><div data-link></div>') + FinanceUI.card('Registration Reviews','Review submitted details before adding a vendor to your directory.','<div data-registrations></div>') + '</div>');
                host.querySelector('[data-invite]').onclick=async()=>{const area=host.querySelector('[data-link]');try{const result=await this.api.request('vendor-registrations/invite','POST',{company_id:host.querySelector('[name=invite_company]').value});area.innerHTML='<label class="field">Copy and share this private link<input class="input" readonly value="'+esc(result.url)+'"></label><p>Expires: '+esc(result.expires_at)+'</p>';}catch(error){area.textContent=error.message;}};
                const registrations=await this.api.request('vendor-registrations');
                host.querySelector('[data-registrations]').innerHTML=registrations.rows.map(r=>'<div class="finance-line"><strong>'+esc(r.data?.name||'Registration invitation')+'</strong> · '+esc(r.state)+(r.state==='link_requested'||(r.state==='invited'&&new Date(r.expires_at)<new Date())?'<button class="btn" data-resend="'+r.id+'">Share Link</button>':'')+(r.state==='pending'&&registrations.can_review?'<button class="btn" data-review="'+r.id+'">Review Submission</button>':'')+'</div>').join('')||'<p>No submissions yet.</p>';
                host.querySelectorAll('[data-resend]').forEach(button=>button.onclick=async()=>{try{const result=await this.api.request('vendor-registrations/'+button.dataset.resend+'/resend','POST',{});host.querySelector('[data-link]').innerHTML='<label class="field">New link · valid for 24 hours<input class="input" readonly value="'+esc(result.url)+'"></label>';button.disabled=true;}catch(error){host.querySelector('[data-link]').textContent=error.message;}});
                host.querySelectorAll('[data-review]').forEach(button=>button.onclick=()=>{const r=registrations.rows.find(r=>r.id==button.dataset.review),m=this.dialog('Review subcontractor registration');m.content.innerHTML='<dl class="hr-detail">'+Object.entries(r.data).map(([key,value])=>'<dt>'+esc(FinanceUI.label(key))+'</dt><dd>'+esc(value)+'</dd>').join('')+'</dl><p>Approval creates a vendor record available for purchase orders.</p><div class="actions"><button class="btn primary" data-decision="approve">Approve Registration</button><button class="btn" data-decision="reject">Reject Registration</button></div><p role="alert" data-error></p>';m.content.querySelectorAll('[data-decision]').forEach(b=>b.onclick=async()=>{if(m.busy)return;m.busy=true;try{await this.api.request('vendor-registrations/'+r.id+'/'+b.dataset.decision,'POST',{});m.busy=false;m.close();await this.vendors(host);}catch(error){m.content.querySelector('[data-error]').textContent=error.message;}finally{m.busy=false;}});});
                const linkArea=host.querySelector('[data-link]');
                const observer=new MutationObserver(()=>{const input=linkArea.querySelector('input');if(!input||linkArea.querySelector('[data-copy]'))return;linkArea.insertAdjacentHTML('beforeend','<div class="actions"><button class="btn" data-copy>Copy Link</button><button class="btn primary" data-share>Share Link</button></div><p data-share-status role="status"></p>');linkArea.querySelector('[data-copy]').onclick=async()=>{try{await navigator.clipboard.writeText(input.value);linkArea.querySelector('[data-share-status]').textContent='Link copied.';}catch(error){input.select();linkArea.querySelector('[data-share-status]').textContent='Select and copy the link above.';}};linkArea.querySelector('[data-share]').onclick=async()=>{if(navigator.share){try{await navigator.share({title:'Subcontractor registration',text:'Please register within 24 hours.',url:input.value});}catch(error){}}else linkArea.querySelector('[data-copy]').click();};});observer.observe(linkArea,{childList:true});
                const edit = (v={}) => {
                    const page = this.page('vendors');
                    page.host.classList.add('vendor-editor');
                    const heading = page.host.querySelector('.heading');
                    heading.innerHTML = '<div><p class="vendor-eyebrow">Vendors &amp; Subcontractors</p><h2>' + (v.id ? 'Edit Vendor Profile' : 'Register a Vendor or Subcontractor') + '</h2><p class="vendor-description">' + (v.id ? 'Keep business and contact details up to date.' : 'Add their business details to your company’s vendor directory.') + '</p></div><button class="btn" type="button" data-close>Back to Vendors</button>';
                    heading.querySelector('[data-close]').onclick = page.close;
                    const labels = {name:'Business Name',tax_id:'Tax Identification Number (TIN)',company_registry:'SSM / Registration Number',phone:'Phone Number',mobile:'Mobile Number',email:'Email Address',website:'Website',street1:'Address Line 1',street2:'Address Line 2',city:'City / State',zip:'Postcode',reference:'Vendor Reference'};
                    const placeholders = {name:'Enter the registered business name',company_registry:'e.g. 202601012345',tax_id:'Enter the tax identification number',phone:'e.g. +60 3 1234 5678',mobile:'e.g. +60 12 345 6789',email:'e.g. accounts@company.com',website:'e.g. https://company.com',street1:'Building, unit and street name',street2:'Area or additional address details',city:'e.g. Shah Alam, Selangor',zip:'e.g. 40000',reference:'Your internal vendor code or reference'};
                    const autocomplete = {name:'organization',phone:'tel',email:'email',website:'url',street1:'address-line1',street2:'address-line2',zip:'postal-code'};
                    const field = key => '<label class="field" for="vendor-' + key + '"><span data-label="' + key + '">' + esc(labels[key]) + (key === 'name' ? ' <span class="vendor-required" aria-hidden="true">*</span>' : '') + '</span><input class="input" id="vendor-' + key + '" name="' + key + '" type="' + (key === 'email' ? 'email' : ['phone','mobile'].includes(key) ? 'tel' : 'text') + '" value="' + esc(v[key]) + '" placeholder="' + esc(placeholders[key]) + '" maxlength="255"' + (autocomplete[key] ? ' autocomplete="' + autocomplete[key] + '"' : '') + (key === 'name' ? ' required' : '') + '></label>';
                    const section = (number, title, description, contents) => '<section class="vendor-section" aria-labelledby="vendor-section-' + number + '"><header class="vendor-section-heading"><span class="vendor-section-number" aria-hidden="true">' + number + '</span><div><h3 id="vendor-section-' + number + '">' + title + '</h3><p>' + description + '</p></div></header><div class="formgrid">' + contents + '</div></section>';
                    page.content.innerHTML = '<form class="vendor-form"><p class="vendor-form-guide"><span class="vendor-required" aria-hidden="true">*</span> Required fields. You can add or update other details later.</p>'
                        + section('01', 'Business Details', 'Choose the company this vendor belongs to and enter their registered details.', this.select('company_id','Your Company',data.companies,v.company_id||data.companies[0]?.id) + this.select('account_type','Vendor Type',[{id:'company',name:'Company'},{id:'individual',name:'Individual'}],v.account_type||'company') + field('name') + field('company_registry') + field('tax_id'))
                        + section('02', 'Contact Details', 'Use the email address that should receive purchase orders.', field('email') + field('phone') + field('mobile') + field('website'))
                        + section('03', 'Business Address', 'Enter the vendor’s mailing or registered business address.', field('street1') + field('street2') + field('city') + field('zip'))
                        + section('04', 'Internal Details', 'Optional references and notes for your team.', field('reference') + '<label class="field vendor-full-width" for="vendor-comment">Internal Notes<textarea class="input" id="vendor-comment" name="comment" rows="4" maxlength="5000" placeholder="Add payment instructions, contact preferences or other notes for your team.">' + esc(['<p></p>','<p><br></p>'].includes(v.comment) ? '' : v.comment) + '</textarea></label>')
                        + '<p class="notice hidden" role="alert" tabindex="-1" data-error></p><footer class="vendor-form-footer"><p>Your changes are saved when you select Save Vendor.</p><div class="actions"><button class="btn" type="button" data-cancel>Cancel</button><button class="btn primary" type="submit">Save Vendor</button></div></footer></form>';
                    page.content.querySelector('[data-cancel]').onclick = page.close;
                    const form = page.content.querySelector('form');
                    const updateNameLabel = () => { form.querySelector('[data-label="name"]').innerHTML = (form.elements.account_type.value === 'individual' ? 'Full Name' : 'Business Name') + ' <span class="vendor-required" aria-hidden="true">*</span>'; form.elements.name.autocomplete = form.elements.account_type.value === 'individual' ? 'name' : 'organization'; form.elements.name.placeholder = form.elements.account_type.value === 'individual' ? 'Enter the individual’s full name' : placeholders.name; };
                    form.elements.account_type.onchange = updateNameLabel;
                    updateNameLabel();
                    form.onsubmit = async e => {
                        e.preventDefault();
                        if (page.busy || !form.reportValidity()) return;
                        const errorNotice = form.querySelector('[data-error]');
                        const save = form.querySelector('[type="submit"]');
                        const payload = Object.fromEntries(new FormData(form));
                        errorNotice.classList.add('hidden');
                        page.busy = true;
                        form.inert = true;
                        save.textContent = 'Saving…';
                        heading.querySelector('[data-close]').disabled = true;
                        try {
                            await this.api.request('vendors' + (v.id ? '/' + v.id : ''), v.id ? 'PUT' : 'POST', payload);
                            page.busy = false;
                            page.close();
                            await this.vendors(host);
                        } catch (error) {
                            errorNotice.textContent = error.message;
                            errorNotice.classList.remove('hidden');
                        } finally {
                            page.busy = false;
                            form.inert = false;
                            save.textContent = 'Save Vendor';
                            heading.querySelector('[data-close]').disabled = false;
                            if (!errorNotice.classList.contains('hidden')) { errorNotice.focus(); errorNotice.scrollIntoView({block:'center',behavior:'smooth'}); }
                        }
                    };
                };
                host.querySelector('[data-new]')?.addEventListener('click',()=>edit());
                host.querySelectorAll('[data-vendor]').forEach(b=>b.onclick=()=>edit(data.rows.find(v=>v.id==b.dataset.vendor)));
                if(initialVendor)host.querySelector('[data-vendor="'+initialVendor+'"]')?.click();
                if(createVendor)host.querySelector('[data-new]')?.click();
            } catch(error) { host.innerHTML='<p class="notice" role="alert">'+esc(error.message)+'</p>'; }
        }
        async emailSettings(companyId, message = '') {
            const modal = this.dialog('Email settings');
            modal.content.innerHTML='<p role="status">Loading email settings…</p>';
            try {
                const data = await this.api.request('finance/email-settings?company_id='+companyId);
                if(!modal.host.isConnected)return;
                const v = data.values;
                modal.content.innerHTML='<p class="muted">Use the SMTP details supplied by your email provider. Settings apply to this company’s confirmed purchase orders.</p><form><label class="finance-check"><input type="checkbox" name="enabled" '+(data.enabled?'checked':'')+'> Automatically Email Confirmed POs</label>'
                    + FinanceUI.card('Sender Details','This name and email address will appear on outgoing PO emails.','<div class="formgrid">'+this.input('from_name','Sender Name',v.from_name,'text',true)+this.input('from_address','Sender Email Address',v.from_address,'email',true)+'</div>')
                    + FinanceUI.card('Email Server','Enter your provider’s SMTP connection and account details.','<div class="formgrid">'+this.input('host','SMTP Host',v.host,'text',true)+this.select('encryption','Encryption',[{id:'tls',name:'STARTTLS (Port 587 / 2525)'},{id:'ssl',name:'SSL / TLS (Port 465)'}],v.encryption)+this.select('port','SMTP Port',[{id:587,name:'587'},{id:465,name:'465'},{id:2525,name:'2525'}],v.port)+this.input('username','SMTP Username',v.username,'text',true)+this.input('password','SMTP Password','','password')+'</div><p class="muted">'+(data.password_saved?'A password is saved. Leave this field blank to keep it.':'No password saved yet.')+'</p><label class="finance-check"><input type="checkbox" name="clear_password"> Remove Saved Password</label>')
                    + '<p class="notice">Test recipient: '+esc(data.test_recipient)+'. Save settings before testing. To resend an existing unsent PO, open its details and select Retry PO Email.</p><p role="status" data-mail-status>'+esc(message||(data.tested_at?'Last test accepted: '+new Date(data.tested_at).toLocaleString():''))+'</p><p class="notice hidden" data-error role="alert"></p><div class="modal-actions"><button class="btn primary" type="submit">Save Email Settings</button><button class="btn" type="button" data-test '+(!data.password_saved?'disabled':'')+'>Send Test Email</button></div></form>';
                const form=modal.content.querySelector('form');
                form.elements.password.autocomplete='new-password';
                form.elements.password.placeholder=data.password_saved?'Saved — leave blank to keep':'';
                form.elements.encryption.onchange=()=>{form.elements.port.value=form.elements.encryption.value==='ssl'?'465':'587';};
                const test=form.querySelector('[data-test]');
                form.oninput=()=>{test.disabled=true;form.querySelector('[data-mail-status]').textContent='Save your changes before testing.';};
                const fail=error=>{const node=form.querySelector('[data-error]');node.textContent=error.message;node.classList.remove('hidden');};
                form.onsubmit=async e=>{e.preventDefault();if(modal.busy||!form.reportValidity())return;modal.busy=true;form.inert=true;try{const values=Object.fromEntries([...form.elements].filter(n=>n.name).map(n=>[n.name,n.type==='checkbox'?n.checked:n.value||null]));await this.api.request('finance/email-settings','POST',{company_id:companyId,revision:data.revision,...values});modal.busy=false;modal.close();this.emailSettings(companyId,'Email settings saved.');}catch(error){fail(error);}finally{modal.busy=false;form.inert=false;}};
                test.onclick=async()=>{if(modal.busy)return;modal.busy=true;form.inert=true;try{const result=await this.api.request('finance/email-settings/test','POST',{company_id:companyId,revision:data.revision});form.querySelector('[data-mail-status]').textContent=result.message;}catch(error){fail(error);}finally{modal.busy=false;form.inert=false;}};
            } catch(error){modal.content.innerHTML='<p class="notice" role="alert">'+esc(error.message)+'</p>';}
        }
        async configuration(host, companyId = null, profile = false) {
            host.innerHTML = '<p role="status">Loading document configuration…</p>';
            try {
                const data = await this.api.request('finance/configuration' + (companyId ? '?company_id=' + companyId : ''));
                const settings = data.settings;
                host.classList.add('finance-settings');
                const textArea = key => '<label class="field">' + esc(FinanceUI.label(key)) + '<textarea class="input" name="' + key + '" rows="4">' + esc(settings[key]) + '</textarea></label>';
                host.innerHTML = '<div class="heading"><div><h2>' + (profile ? 'Company Profile' : 'Document Settings') + '</h2><p class="muted">Manage company branding, document defaults and numbering. Existing documents keep their saved details.</p></div>' + (!profile ? '<button class="btn" type="button" data-email-settings>Email Settings</button>' : '') + '</div><form enctype="multipart/form-data">'
                    + FinanceUI.card('Company Details','Choose the company and enter the information shown on its documents.','<div class="formgrid">' + this.select('company_id','Company',data.companies,data.company_id) + ['display_name','registration_number','tax_number','email','phone'].map(k => this.input(k,FinanceUI.label(k),settings[k],k==='email'?'email':k==='phone'?'tel':'text')).join('') + '</div>')
                    + FinanceUI.card('Branding & Contact Information','Your logo and contact details appear on new purchase orders and invoices.','<div class="finance-logo-upload">' + (settings.logo_data ? '<img class="finance-logo" alt="Current company logo" src="' + esc(settings.logo_data) + '">' : '<p class="muted">No Logo Uploaded</p>') + '<div><label class="field">Company Logo<input class="input" name="logo" type="file" accept="image/png,image/jpeg,image/webp"><span class="finance-field-help">PNG, JPEG or WebP · Up to 512 KB</span></label><label class="finance-check"><input type="checkbox" name="remove_logo"> Remove Current Logo</label></div></div><div class="formgrid">' + textArea('address') + textArea('bank_details') + '</div>')
                    + '<div' + (profile?' hidden':'') + '>' + FinanceUI.card('Terms & Footer','Set defaults for new documents. You can review these when preparing each document.','<div class="formgrid">' + ['po_terms','invoice_terms','footer'].map(textArea).join('') + '</div>')
                    + FinanceUI.card('Document Numbering','Preview the next reference before saving. Numbering cannot move backwards.', ['po','invoice'].map(k => '<fieldset class="finance-line"><legend>' + (k==='po'?'Purchase Order':'Invoice') + ' Numbering</legend><div class="formgrid">' + this.input(k+'_prefix','Prefix',settings[k+'_prefix']) + this.input(k+'_suffix','Suffix',settings[k+'_suffix']) + this.input(k+'_padding','Number of Digits',settings[k+'_padding'],'number',true) + this.input(k+'_next','Next Number',settings[k+'_next'],'number',true) + '</div><p class="finance-reference-preview">Next Reference <strong data-preview="' + k + '">' + esc(settings[k+'_preview']) + '</strong></p></fieldset>').join('') + '<p class="muted">Available tokens: %(year), %(y), %(month), %(day). Previewing does not use a number.</p>') + '</div>'
                    + '<p class="notice hidden" data-error role="alert"></p><div class="modal-actions"><span data-saved role="status"></span><button class="btn primary" type="submit">Save ' + (profile?'Company Profile':'Document Settings') + '</button></div></form>';
                host.querySelector('[data-email-settings]')?.addEventListener('click',()=>this.emailSettings(data.company_id));
                const form = host.querySelector('form');
                form.elements.company_id.onchange = () => this.configuration(host, Number(form.elements.company_id.value), profile);
                const preview = () => { const now = new Date(), map = {'%(year)':String(now.getFullYear()),'%(y)':String(now.getFullYear()).slice(-2),'%(month)':String(now.getMonth()+1).padStart(2,'0'),'%(day)':String(now.getDate()).padStart(2,'0')}; const replace = s => Object.entries(map).reduce((v,[a,b])=>v.split(a).join(b),s); for (const k of ['po','invoice']) form.querySelector('[data-preview="'+k+'"]').textContent = replace(form.elements[k+'_prefix'].value) + form.elements[k+'_next'].value.padStart(Math.min(10, Math.max(1, Number(form.elements[k+'_padding'].value))), '0') + replace(form.elements[k+'_suffix'].value); };
                form.oninput = preview;
                for (const k of ['po','invoice']) { form.elements[k+'_padding'].step = '1'; form.elements[k+'_padding'].min = '1'; form.elements[k+'_padding'].max = '10'; form.elements[k+'_next'].step = '1'; form.elements[k+'_next'].min = '1'; }
                let busy = false;
                form.onsubmit = async e => { e.preventDefault(); if (busy || !form.reportValidity()) return; busy = true; form.inert = true;
                    const body = new FormData(); body.append('company_id',data.company_id); body.append('revision',data.revision); body.append('remove_logo',form.elements.remove_logo.checked ? '1' : '0');
                    for (const node of form.querySelectorAll('input[name],textarea[name]')) if (!['company_id','logo','remove_logo'].includes(node.name)) body.append('settings['+node.name+']',node.value);
                    if (form.elements.logo.files[0]) body.append('logo',form.elements.logo.files[0]);
                    try { const response = await fetch(this.api.base+'/finance/configuration',{method:'POST',credentials:'same-origin',headers:{Accept:'application/json','X-CSRF-TOKEN':this.api.csrf},body}); const result = await response.json(); if (!response.ok) throw Error(Object.values(result.errors || {}).flat().join(' ') || result.message || 'Unable to save configuration.'); await this.configuration(host,data.company_id,profile); host.querySelector('[data-saved]').textContent = 'Settings saved · version '+result.revision; }
                    catch(error) { const notice = form.querySelector('[data-error]'); notice.textContent = error.message; notice.classList.remove('hidden'); }
                    finally { busy = false; form.inert = false; }
                };
            } catch(error) { host.innerHTML = '<p class="notice" role="alert">'+esc(error.message)+'</p>'; }
        }
    }
    root.NorthwestNativeFinance = NativeFinance;
})(globalThis);
