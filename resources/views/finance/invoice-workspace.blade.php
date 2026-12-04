<x-filament-panels::layout.base :livewire="$livewire">
    <style>
        .v2-invoice-sidebar{position:fixed;inset:0 auto 0 0;width:220px;background:#fff;border-right:1px solid #e5e7ef;padding:28px 18px;z-index:20;overflow:auto}.v2-invoice-brand{font-size:28px;font-weight:750;color:#192036;letter-spacing:-1px}.v2-invoice-sidebar p{color:#65718b;margin:4px 0 32px}.v2-invoice-sidebar nav{display:grid;gap:8px}.v2-invoice-sidebar a{padding:12px 14px;border-radius:9px;color:#536078;display:flex;align-items:center;gap:12px;text-decoration:none;font-weight:600}.v2-invoice-sidebar a[aria-current]{color:#5141df;background:#f0edff}.v2-invoice-sidebar svg{width:20px;height:20px}.v2-invoice-topbar{margin-left:220px;height:78px;position:sticky;top:0;background:#fff;border-bottom:1px solid #e5e7ef;display:flex;align-items:center;justify-content:space-between;padding:0 32px;z-index:19}.v2-invoice-topbar small{display:block;color:#65718b}.v2-invoice-main{margin-left:220px;padding:28px 32px;min-width:0}.v2-invoice-main .fi-page{max-width:none}.v2-invoice-main .fi-header-actions{flex-wrap:wrap}.v2-invoice-main .fi-ta-content{overflow:auto}.v2-invoice-brand small{font-size:11px;color:#5141df;letter-spacing:0;background:#f0edff;padding:5px;border-radius:6px}.dark .v2-invoice-sidebar,.dark .v2-invoice-topbar{background:#151c2b;border-color:#303a4b}.dark .v2-invoice-brand{color:#f5f7ff}.dark .v2-invoice-sidebar a{color:#c2cbe0}.dark .v2-invoice-sidebar a[aria-current]{color:#c9bcff;background:#31294e}@media(max-width:900px){.v2-invoice-sidebar{position:static;width:auto;padding:14px}.v2-invoice-brand{font-size:22px}.v2-invoice-sidebar p{margin:2px 0 12px}.v2-invoice-sidebar nav{display:flex;overflow:auto;gap:4px}.v2-invoice-sidebar a{white-space:nowrap;padding:8px;font-size:13px}.v2-invoice-sidebar svg{display:none}.v2-invoice-topbar{margin:0;padding:0 16px;height:60px}.v2-invoice-main{margin:0;padding:20px 14px}}
    .v2-workspace-submenu{margin-left:18px;border-left:1px solid #e5e7ef;padding-left:10px}.v2-workspace-submenu summary{font-size:12px;color:#65718b;cursor:pointer;padding:8px}.v2-invoice-sidebar .v2-workspace-submenu a{font-size:12px;padding:9px}.v2-invoice-sidebar nav{gap:2px}</style>
    <aside class="v2-invoice-sidebar" aria-label="Main navigation">
        <div class="v2-invoice-brand">Northwest <small>V2</small></div><p>ERP workspace</p>
        <nav>
            @foreach (['dashboard' => ['Overview','heroicon-o-squares-2x2'], 'projects' => ['Projects','heroicon-o-briefcase'], 'tracker' => ['Project Tracker','heroicon-o-table-cells'], 'finance' => ['Finance','heroicon-o-credit-card'], 'people' => ['Employees & HR','heroicon-o-users']] as $key => [$label,$icon])
                <a href="{{ url('/admin/v2/project-progress').'?module='.$key }}" @if($key === 'finance') aria-current="page" @endif><x-filament::icon :icon="$icon" />{{ $label }}</a>
                @if(in_array($key, ['finance','people']))
                    <details class="v2-workspace-submenu" @if($key==='finance') open @endif>
                        <summary>{{ $key==='finance' ? 'Finance modules' : 'HR modules' }}</summary>
                        @php
                            $sections=$key==='finance' ? ['work-orders'=>'Work Orders & Margins','purchase-orders'=>'Purchase Orders','bills'=>'Vendor Bills','vendors'=>'Vendors & Subcontractors','quotations'=>'Quotations','invoices'=>'Customer Invoices','payments'=>'Money In','vendor-payments'=>'Money Out','expenses'=>'Expense Claims','items'=>'Items','configuration'=>'Document Settings'] : ['employees'=>'Staff Directory','departments'=>'Departments','documents'=>'Employment Documents','checklists'=>'Joining & Leaving','attendance'=>'Attendance','leave'=>'Time Off','expenses'=>'Expense Claims','compensation'=>'Salary Setup','payroll'=>'Payroll Runs','payroll-rules'=>'Payroll Settings','self-service'=>'My Workspace'];
                        @endphp
                        @foreach($sections as $section=>$sectionLabel)
                            <a href="{{ $section==='invoices' ? url('/admin/v2/invoices') : url('/admin/v2/project-progress').'?module='.$key.'&section='.$section }}" @if($section==='invoices') aria-current="page" @endif>{{ $sectionLabel }}</a>
                        @endforeach
                    </details>
                @endif

            @endforeach
        </nav>
    </aside>
    <header class="v2-invoice-topbar"><div><small>Company workspace</small><strong>Finance</strong></div><span>{{ filament()->getUserName(filament()->auth()->user()) }}</span></header>
    <main class="v2-invoice-main" id="fi-main-content">{{ $slot }}</main>
</x-filament-panels::layout.base>
