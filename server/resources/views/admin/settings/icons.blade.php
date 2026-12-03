{{-- Settings > App icons (kit). The icons of the app that the admin may replace: the bottom bar's tabs and the icons the installed features name in their feature.json
     (App\Support\AppIcons). The picture inside the app is the default; an upload shows instead of it, and "Use the default" brings it back. One form holds every file
     (AppIconsController@update); each "Use the default" is its own small form, reached by the slot's form attribute (a form cannot sit inside a form). --}}
@php
    $groups = \App\Support\AppIcons::groups();
    $uploads = \App\Support\AppIcons::uploads();
    $canEdit = ($admin = \Encore\Admin\Facades\Admin::user()) && ($admin->can('*') || $admin->can('edit-settings'));
@endphp
<div id="appIconsSettings" class="settings-section">
    @if ($groups === [])
        <x-panel.card :title="__('App icons')">
            <x-panel.empty :title="__('No icons to replace yet')" icon="fa fa-picture-o">{{ __('The icons come from the features you install: a feature that puts an icon in the app lists it here.') }}</x-panel.empty>
        </x-panel.card>
    @else
        @foreach ($groups as $group)
            @foreach ($group['icons'] as $icon)
                @if ($canEdit && isset($uploads[$icon['key']]))
                    <form id="icon-reset-{{ md5($icon['key']) }}" action="{{ route('admin.app-icons.reset') }}" method="POST">@csrf<input type="hidden" name="key" value="{{ $icon['key'] }}"></form>
                @endif
            @endforeach
        @endforeach
        <form action="{{ route('admin.app-icons.update') }}" method="POST" enctype="multipart/form-data">
            @csrf
            @foreach ($groups as $group)
                <x-panel.form-section :title="$group['title']" icon="fa fa-picture-o" :description="$loop->first ? __('The picture inside the app is the default. A picture you upload here shows instead of it, and the app picks it up the next time it starts.') : null">
                    @foreach ($group['sections'] as $section)
                    @if ($section['title'] !== null)
                        <h4 class="span-2 pnl-row-title" data-icons-row="{{ $section['row'] }}">{{ $section['title'] }}</h4>
                    @endif
                    <div class="pnl-imgslots span-2">
                        @foreach ($section['icons'] as $icon)
                            @php
                                $row = $uploads[$icon['key']] ?? null;
                                $shown = $row ? \App\Support\AppIcons::link((string) $row->path, (string) $row->updated_at) : \App\Support\AppIcons::defaultUrl($icon);
                                $formats = strtoupper(implode(', ', $icon['formats']));
                                $hint = is_array($icon['ratio'] ?? null)
                                    ? __('Allowed: :formats, a :ratio picture, :min to :max pixels wide, up to :kb KB', ['formats' => $formats, 'ratio' => $icon['ratio'][0] . ':' . $icon['ratio'][1], 'min' => $icon['min_width'] ?? \App\Support\AppIconFile::MIN_SIDE, 'max' => $icon['max_width'] ?? \App\Support\AppIconFile::MAX_SIDE, 'kb' => $icon['max_kb']])
                                    : __('Allowed: :formats, a square picture, up to :kb KB', ['formats' => $formats, 'kb' => $icon['max_kb']]);
                            @endphp
                            <x-panel.image-slot :label="$icon['label']" :name="'icons[' . $icon['key'] . ']'" :is-default="$row === null" :reset-form="$canEdit && $row ? 'icon-reset-' . md5($icon['key']) : null" :hint="$hint">
                                @if ($shown !== '')
                                    <img src="{{ $shown }}" alt="">
                                @else
                                    <span class="pnl-hint">{{ __('Bundled in the app') }}</span>
                                @endif
                            </x-panel.image-slot>
                        @endforeach
                    </div>
                    @endforeach
                </x-panel.form-section>
            @endforeach
            @if ($canEdit)
                <x-panel.save-bar attached :more="false" />
            @endif
        </form>
    @endif
</div>
