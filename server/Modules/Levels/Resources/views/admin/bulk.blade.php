{{-- Bulk creation of a ladder's levels with their pictures (kit): many pictures at once, each to its own level by the number in the file name or by the order of the files.
     The files go in batches of $perBatch to levels-bulk-images (a server takes only so many files in one request); the report fills as the batches come back.
     The notice, the progress and the button are parts of the one form card (the card's grid spaces the first two, its foot holds the button), not blocks laid one
     under the other with nothing between them. --}}
<div id="levelBulk">
    <form id="levelBulkForm" action="{{ route('admin.level-bulk-images.upload') }}" method="POST" enctype="multipart/form-data" data-batch="{{ $perBatch }}">
        @csrf
        <x-panel.form-section :title="__('Bulk create levels with images')" icon="fa fa-picture-o" :description="__('Choose many pictures at once; each one goes to its own level')">
            <x-panel.alert tone="info" class="span-2">{{ __('Editing a level changes the level of every user on that ladder, up or down, in the background.') }}</x-panel.alert>

            <x-panel.field :label="__('Level type')" for="bulk_level_type">
                <div class="pnl-selectwrap">
                    <select name="level_type" id="bulk_level_type" class="pnl-select" required>
                        @foreach ($types as $type => $name)
                            <option value="{{ $type }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
            </x-panel.field>

            <x-panel.field :label="__('Which level is each picture')" for="bulk_mode" :hint="__('By the number in the file name (level-12.png is level 12), or by the order of the file names starting at a level')">
                <div class="pnl-selectwrap">
                    <select name="mode" id="bulk_mode" class="pnl-select">
                        <option value="name">{{ __('By the number in the file name') }}</option>
                        <option value="order">{{ __('By the order of the files') }}</option>
                    </select>
                </div>
            </x-panel.field>

            <x-panel.field :label="__('First level')" for="bulk_start_level" id="bulkStartWrap" hidden>
                <input type="number" name="start_level" id="bulk_start_level" class="pnl-input" dir="ltr" min="1" max="{{ $maxLevel }}" value="1">
            </x-panel.field>

            <x-panel.file-field name="files" id="bulk_files" :label="__('Pictures')" :multiple="true" :image="true" class="span-2"
                                :hint="__('PNG, JPG, WEBP or GIF, up to 2 MB each')" :max="2097152" />

            <div class="pnl-field span-2">
                <label class="pnl-label" for="bulk_create_missing">
                    <input type="checkbox" name="create_missing" id="bulk_create_missing" value="1">
                    {{ __('Create the levels that do not exist yet, with the exp of a curve') }}
                </label>
            </div>

            <div id="bulkCurve" class="pnl-fgrid span-2" hidden>
                <x-panel.field :label="__('Number of levels')" for="bulk_levels_count">
                    <input type="number" name="levels_count" id="bulk_levels_count" class="pnl-input" dir="ltr" min="1" max="{{ $maxLevel }}" value="100">
                </x-panel.field>
                <x-panel.field :label="__('XP of first level')" for="bulk_first_exp">
                    <input type="number" name="first_exp" id="bulk_first_exp" class="pnl-input" dir="ltr" min="1" value="{{ \Modules\Levels\Services\LevelCurveService::DEFAULT_FIRST_EXP }}">
                </x-panel.field>
                <x-panel.field :label="__('XP of last level (coins)')" for="bulk_last_exp" :hint="__('1 coin = 1 point. The levels in between are spread smoothly from the first to this one')">
                    <input type="number" name="last_exp" id="bulk_last_exp" class="pnl-input" dir="ltr" min="1" max="{{ \Modules\Levels\Services\LevelCurveService::MAX_LAST_EXP }}" value="{{ \Modules\Levels\Services\LevelCurveService::DEFAULT_LAST_EXP }}">
                </x-panel.field>
            </div>

            <x-panel.alert tone="danger" class="span-2" id="bulkError" hidden><span id="bulkErrorText"></span></x-panel.alert>

            {{-- the bar alone, its words are the label of the field: the kit draws its own label inside the component, which the kit's old .pnl-progress rule (8px high, overflow hidden) clips with the bar under it --}}
            <div id="bulkProgressWrap" class="pnl-field span-2" role="group" aria-labelledby="bulkProgressLabel" hidden>
                <span class="pnl-label" id="bulkProgressLabel">{{ __('Uploading') }} <bdi dir="ltr" id="bulkProgressFigure">0%</bdi></span>
                <x-panel.progress :value="0" :label="null" :show-value="false" id="bulkProgress" />
            </div>

            <x-slot:foot>
                <x-panel.button type="submit" variant="primary" id="bulkStart" icon="fa fa-upload">{{ __('Create the levels') }}</x-panel.button>
            </x-slot:foot>
        </x-panel.form-section>
    </form>

    <div id="bulkReportWrap" hidden>
        <x-panel.table :title="__('Result')" icon="fa fa-list">
            <table class="pnl-table">
                <thead>
                    <tr>
                        <th>{{ __('File') }}</th>
                        <th>{{ __('Level') }}</th>
                        <th>{{ __('Result') }}</th>
                    </tr>
                </thead>
                <tbody id="bulkReportRows"></tbody>
            </table>
        </x-panel.table>
    </div>

    <script>
        (function () {
            const form = document.getElementById('levelBulkForm');
            const batchSize = parseInt(form.dataset.batch, 10) || 8;
            const mode = document.getElementById('bulk_mode');
            const startWrap = document.getElementById('bulkStartWrap');
            const createMissing = document.getElementById('bulk_create_missing');
            const curve = document.getElementById('bulkCurve');
            const input = document.getElementById('bulk_files');
            const button = document.getElementById('bulkStart');
            const errBox = document.getElementById('bulkError');
            const errText = document.getElementById('bulkErrorText');
            const progressWrap = document.getElementById('bulkProgressWrap');
            const reportWrap = document.getElementById('bulkReportWrap');
            const rows = document.getElementById('bulkReportRows');
            const words = {
                updated: @json(__('Picture saved')),
                created: @json(__('Level created')),
                none: @json(__('Choose the pictures first')),
            };

            function sync() {
                startWrap.hidden = mode.value !== 'order';
                curve.hidden = !createMissing.checked;
            }
            mode.addEventListener('change', sync);
            createMissing.addEventListener('change', sync);
            sync();

            function showError(message) {
                errText.textContent = message;
                errBox.hidden = false;
                errBox.style.display = 'flex';
            }

            function addRow(file, level, text, failed) {
                const tr = document.createElement('tr');
                [file, level === null || level === undefined ? '' : String(level), text].forEach(function (value, i) {
                    const td = document.createElement('td');
                    td.textContent = value;
                    if (i === 0) td.dir = 'ltr';
                    if (i === 2 && failed) td.className = 'pnl-t-danger';
                    tr.appendChild(td);
                });
                rows.appendChild(tr);
            }

            function setProgress(done, total) {
                const percent = total === 0 ? 0 : Math.round(done * 100 / total);
                const bar = document.querySelector('#bulkProgress .pnl-progress__bar');
                bar.setAttribute('aria-valuenow', String(percent));
                bar.querySelector('i').style.setProperty('--p', percent + '%');
                document.getElementById('bulkProgressFigure').textContent = percent + '%';
            }

            form.addEventListener('submit', async function (event) {
                event.preventDefault();
                errBox.hidden = true;
                errBox.style.display = 'none';

                const files = Array.from(input.files || []);
                if (files.length === 0) {
                    showError(words.none);
                    return;
                }
                // the order of the names is the order of the levels, so the whole selection is sorted once here and every batch says where its files stand in it
                files.sort(function (a, b) { return a.name.localeCompare(b.name, undefined, {numeric: true}); });

                button.disabled = true;
                rows.innerHTML = '';
                progressWrap.hidden = false;
                reportWrap.hidden = false;
                setProgress(0, files.length);

                let done = 0;
                for (let from = 0; from < files.length; from += batchSize) {
                    const batch = files.slice(from, from + batchSize);
                    const body = new FormData(form);
                    body.delete('files[]');
                    batch.forEach(function (file, i) {
                        body.append('files[]', file);
                        body.append('positions[]', String(from + i));
                    });

                    let data;
                    try {
                        const response = await fetch(form.action, {
                            method: 'POST',
                            headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
                            body: body,
                        });
                        data = await response.json();
                        if (!response.ok || !data.status) {
                            throw new Error(data.message || Object.values(data.errors || {}).flat().join(' — ') || response.statusText);
                        }
                    } catch (e) {
                        showError(e.message);
                        batch.forEach(function (file) { addRow(file.name, null, e.message, true); });
                        break;
                    }

                    data.files.forEach(function (row) {
                        addRow(row.name, row.level, row.result === "failed" ? row.reason : words[row.result], row.result === "failed");
                    });
                    done += batch.length;
                    setProgress(done, files.length);
                }
                button.disabled = false;
            });
        })();
    </script>
</div>
