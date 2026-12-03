{{-- Menu Order (auth/menu): the platform administrator's arrangement of the sidebar, drawn with the kit - one tree (x-panel.tree) where a drag, a drop into a section, an edit in the dialog
     or "Remove" is saved the moment it is made (App\Admin\Controllers\MenuController answers each as JSON), and the rows removed from the sidebar listed apart, to bring back.
     The sidebar on the side is replaced after every saved change. Nothing here says "ROOT", "URI" or a Font Awesome class: a section is a "main section", the address is the
     path of the page, the icon is picked from a grid, the roles and the permission are named in the panel language. --}}
@php
    $hiddenList = [];
    $collectHidden = function (array $items, ?string $parentTitle) use (&$collectHidden, &$hiddenList): void {
        foreach ($items as $n) {
            if ($n['hidden']) {
                $hiddenList[] = $n + ['parentTitle' => $parentTitle];
                continue;
            }
            $collectHidden($n['children'], $n['title']);
        }
    };
    $collectHidden($nodes, null);
    $roleNames = collect($roles)->pluck('name', 'id')->all();
    $sections = [];
    foreach ($nodes as $n) {
        if ($n['section'] && ! $n['hidden']) { $sections[$n['id']] = $n['title']; }
    }
    $toTree = function (array $items) use (&$toTree): array {
        $out = [];
        foreach ($items as $n) {
            if ($n['hidden']) { continue; }
            $chips = [];
            if ($n['off']) { $chips[] = [__('Feature is off'), 'warning']; }
            if (! $n['section'] && $n['permission'] === '' && $n['roles'] !== [] && ! $n['off']) {
                $chips[] = [__('Limited to roles'), 'accent'];
            }
            $out[] = [
                'id' => $n['id'], 'label' => $n['title'], 'icon' => $n['icon'], 'meta' => $n['section'] ? '' : $n['uri'], 'holds' => $n['section'], 'muted' => $n['off'], 'chips' => $chips,
                'data' => ['id' => $n['id'], 'title' => $n['title'], 'icon' => $n['icon'], 'uri' => $n['uri'], 'permission' => $n['permission'], 'roles' => $n['roles'], 'section' => $n['section'], 'hasChildren' => $n['children'] !== []],
                'children' => $toTree($n['children']),
            ];
        }
        return $out;
    };
    $url = admin_url('auth/menu');
    $T = [
        'saveFailed' => __('Could not save the change'), 'added' => __('Added'), 'saved' => __('Saved'), 'removed' => __('Removed from the sidebar'), 'restored' => __('Shown in the sidebar again'),
        'addTitle' => __('Add to the sidebar'), 'editTitle' => __('Edit'), 'removeTitle' => __('Remove from the sidebar?'),
        'removeMessage' => __('The item and the pages inside it leave the sidebar. It stays in the list below, to bring back whenever you like.'), 'removeConfirm' => __('Remove'),
    ];
@endphp
<x-panel.page-head :title="__('Menu Order')" :description="__('Drag an item by its handle to move it, or into a section to put it inside. Every change is saved the moment you make it.')">
    <x-slot:actions>
        <x-panel.button variant="primary" icon="fa fa-plus" data-menu-add>{{ __('Add') }}</x-panel.button>
    </x-slot:actions>
</x-panel.page-head>

<div id="menu-order" data-menu-order data-url="{{ $url }}" data-restore-url="{{ $url }}/:id/restore">
    <x-panel.card>
        <x-panel.tree :nodes="$toTree($nodes)" :move-url="$url . '/move'" refresh=".crs-menu" />
    </x-panel.card>

    @if ($hiddenList !== [])
        <x-panel.card :title="__('Removed from the sidebar')" :subtitle="__('They are not shown to anyone. Bring one back with the eye.')">
            <ul class="pnl-list" data-menu-hidden>
                @foreach ($hiddenList as $h)
                    <li data-hidden-id="{{ $h['id'] }}">
                        <span class="pnl-row-c"><span class="pnl-tree__icon" aria-hidden="true">@if (str_starts_with($h['icon'], 'fa-'))<i class="fa {{ $h['icon'] }}"></i>@else{{ $h['icon'] }}@endif</span>
                            <span class="pnl-col-c"><strong>{{ $h['title'] }}</strong>@if ($h['parentTitle'])<span class="pnl-small pnl-t-muted">{{ $h['parentTitle'] }}</span>@endif</span></span>
                        <x-panel.button size="sm" icon="fa fa-eye" data-menu-restore>{{ __('Show') }}</x-panel.button>
                    </li>
                @endforeach
            </ul>
        </x-panel.card>
    @endif
</div>

<x-panel.modal id="menu-edit" :title="__('Edit')" size="md">
    <form id="menu-form" class="pnl-fgrid" novalidate autocomplete="off">
        <input type="hidden" name="id" value="">
        <x-panel.field :label="__('What is it')" class="span-2">
            <x-panel.choices name="kind" :options="['page' => [__('A page'), __('A link to a screen')], 'section' => [__('A section'), __('Holds pages, and sits in the main list')]]" value="page" :cards="true" />
        </x-panel.field>
        <x-panel.field :label="__('Name')" for="menu-title" :required="true" class="span-2">
            <input class="pnl-input" id="menu-title" name="title" type="text" maxlength="50" required>
        </x-panel.field>
        <x-panel.field :label="__('Where')" for="menu-parent" data-kind-page>
            <div class="pnl-selectwrap">
                <select class="pnl-select" id="menu-parent" name="parent_id">
                    <option value="0">{{ __('Main section') }}</option>
                    @foreach ($sections as $sectionId => $sectionTitle)
                        <option value="{{ $sectionId }}">{{ $sectionTitle }}</option>
                    @endforeach
                </select>
            </div>
        </x-panel.field>
        <x-panel.field :label="__('Page address')" for="menu-uri" :hint="__('The path inside the panel, for example users - or a full link')" data-kind-page>
            <input class="pnl-input" id="menu-uri" name="uri" type="text" maxlength="255" dir="ltr" placeholder="users" autocomplete="off">
        </x-panel.field>
        <x-panel.field :label="__('Icon')" class="span-2">
            <x-panel.icon-picker name="icon" :icons="$icons" :none="__('No icon')" noneValue="•" value="•" />
        </x-panel.field>
        <x-panel.field :label="__('Who sees it')" for="menu-permission" :hint="__('Pick the permission that unlocks it, or leave it open')" data-kind-page>
            <div class="pnl-selectwrap">
                <select class="pnl-select" id="menu-permission" name="permission">
                    <option value="">{{ __('No permission needed') }}</option>
                    @foreach ($permissions as $p)
                        <option value="{{ $p['slug'] }}">{{ $p['name'] }}</option>
                    @endforeach
                </select>
            </div>
        </x-panel.field>
        <x-panel.field :label="__('Roles')" :hint="__('Roles that always see it, besides the holders of the permission')" class="span-2">
            <x-panel.choices name="roles" type="checkbox" :options="$roleNames" :value="[]" />
        </x-panel.field>
    </form>
    <x-slot:foot>
        <x-panel.button variant="ghost" data-modal-close>{{ __('Cancel') }}</x-panel.button>
        <x-panel.button variant="primary" type="submit" form="menu-form" icon="fa fa-check" id="menu-save">{{ __('Save') }}</x-panel.button>
    </x-slot:foot>
</x-panel.modal>

<script data-exec-on-popstate>
    panelReady(function () {
        var page = document.getElementById('menu-order');
        if (!page || page._wired) { return; }
        page._wired = true;
        var T = {!! \Illuminate\Support\Js::from($T) !!};
        var url = page.getAttribute('data-url');
        var form = document.getElementById('menu-form');
        var token = function () { return (document.querySelector('meta[name="csrf-token"]') || {}).content || (window.LA && window.LA.token) || ''; };

        function call(method, path, body) {
            return fetch(path, {
                method: method, credentials: 'same-origin', body: body ? JSON.stringify(body) : null,
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token()}
            }).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (data) {
                    if (!r.ok || data.ok === false) { var e = new Error(data.message || T.saveFailed); e.errors = data.errors || {}; throw e; }
                    return data;
                });
            });
        }
        function done(message) {
            window.adminToast({type: 'success', message: message});
            $.pjax.reload('#pjax-container');
        }
        function clearErrors() {
            form.querySelectorAll('.pnl-field.is-error').forEach(function (f) { f.classList.remove('is-error'); });
            form.querySelectorAll('.pnl-error').forEach(function (n) { n.remove(); });
        }
        function showErrors(errors) {
            clearErrors();
            Object.keys(errors || {}).forEach(function (name) {
                var base = name.split('.')[0];
                var input = form.querySelector('[name="' + base + '"], [name="' + base + '[]"]');
                var field = input && input.closest('.pnl-field');
                if (!field) { return; }
                field.classList.add('is-error');
                var span = document.createElement('span'); span.className = 'pnl-error'; span.setAttribute('role', 'alert'); span.textContent = errors[name][0];
                field.appendChild(span);
            });
        }
        function kind() { return form.querySelector('[name="kind"]:checked').value; }
        function syncKind() {
            var section = kind() === 'section';
            form.querySelectorAll('[data-kind-page]').forEach(function (f) { f.hidden = section; });
        }
        function fill(node) {
            clearErrors();
            form.elements.id.value = node ? node.id : '';
            form.elements.title.value = node ? node.title : '';
            form.elements.uri.value = node ? node.uri : '';
            form.elements.parent_id.value = '0';
            if (node) {
                var holder = document.querySelector('[data-tree-node][data-id="' + node.id + '"]');
                var parent = holder && holder.parentElement.closest('[data-tree-node]');
                form.elements.parent_id.value = parent ? parent.getAttribute('data-id') : '0';
            }
            form.elements.permission.value = node ? node.permission : '';
            var icon = node ? node.icon : '•';
            var tile = form.querySelector('[name="icon"][value="' + icon + '"]');
            (tile || form.querySelector('[name="icon"][value="•"]')).checked = true;
            form.querySelectorAll('[name="roles[]"]').forEach(function (c) { c.checked = !!node && node.roles.indexOf(Number(c.value)) !== -1; });
            form.querySelector('[name="kind"][value="' + (node && node.section ? 'section' : 'page') + '"]').checked = true;
            form.querySelectorAll('[name="kind"]').forEach(function (r) { r.disabled = !!node && node.hasChildren; });
            form.elements.parent_id.querySelectorAll('option').forEach(function (o) { o.disabled = !!node && String(node.id) === o.value; });
            syncKind();
            document.getElementById('menu-edit-title').textContent = node ? T.editTitle : T.addTitle;
        }
        function open(node) {
            fill(node);
            window.adminModal.open('menu-edit');
        }

        page.addEventListener('pnl:tree-edit', function (e) { open(e.detail.node); });
        document.querySelector('[data-menu-add]').addEventListener('click', function () { open(null); });
        form.addEventListener('change', function (e) { if (e.target.name === 'kind') { syncKind(); } });

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var id = form.elements.id.value;
            var section = kind() === 'section';
            var body = {
                title: form.elements.title.value.trim(),
                icon: form.querySelector('[name="icon"]:checked').value,
                parent_id: section ? 0 : Number(form.elements.parent_id.value),
                uri: section ? '' : form.elements.uri.value.trim(),
                permission: section ? '' : form.elements.permission.value,
                roles: [].slice.call(form.querySelectorAll('[name="roles[]"]:checked')).map(function (c) { return Number(c.value); })
            };
            var save = document.getElementById('menu-save');
            save.disabled = true;
            call(id ? 'PUT' : 'POST', id ? url + '/' + id : url, body).then(function () {
                window.adminModal.close('menu-edit');
                done(id ? T.saved : T.added);
            }).catch(function (err) {
                save.disabled = false;
                showErrors(err.errors);
                if (!Object.keys(err.errors || {}).length) { window.adminToast({type: 'error', message: err.message}); }
            });
        });

        page.addEventListener('pnl:tree-remove', function (e) {
            window.adminConfirm({title: T.removeTitle, message: T.removeMessage, confirmText: T.removeConfirm, tone: 'warning'}).then(function (yes) {
                if (!yes) { return; }
                call('DELETE', url + '/' + e.detail.id).then(function () { done(T.removed); }).catch(function (err) { window.adminToast({type: 'error', message: err.message}); });
            });
        });
        page.addEventListener('click', function (e) {
            var back = e.target.closest('[data-menu-restore]');
            if (!back) { return; }
            var id = back.closest('[data-hidden-id]').getAttribute('data-hidden-id');
            call('POST', page.getAttribute('data-restore-url').replace(':id', id)).then(function () { done(T.restored); }).catch(function (err) { window.adminToast({type: 'error', message: err.message}); });
        });
    });
</script>
