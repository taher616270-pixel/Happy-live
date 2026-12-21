<x-panel.modal id="importJsonModal" :title="__('Import Games from JSON')" size="lg">
    <form id="importJsonForm" method="POST" action="{{ $importUrl }}">
        @csrf
        <x-panel.field :label="__('Import from URL')" for="json_url" :hint="__('Enter the URL that returns a JSON array of game objects')">
            <input type="url" id="json_url" name="json_url" class="pnl-input" dir="ltr" value="" placeholder="https://example.com/games.json">
        </x-panel.field>

        <p class="pnl-subhead">{{ __('or') }}</p>

        <x-panel.field :label="__('Paste JSON Data')" for="jsonDataInput">
            <textarea name="json_data" id="jsonDataInput" class="pnl-textarea" rows="10" dir="ltr"
                      placeholder='[
  {
    "gameId": "101",
    "name": "Roulette",
    "full_url": "https://...",
    "hd_url": "https://...",
    "half_url": "https://..."
  }
]'></textarea>
            <div id="jsonValidationMsg" hidden></div>
        </x-panel.field>

        <x-panel.field :label="__('Game Provider Type')" for="game_type" :hint="__('Select which game provider these games belong to')">
            <div class="pnl-selectwrap">
                <select name="game_type" id="game_type" class="pnl-select">
                    <option value="{{ \Modules\GamesUtd\Entities\AllGame::TYPE_UTD_GAMES }}">{{ __('UTD Game') }}</option>
                </select>
            </div>
        </x-panel.field>
    </form>
    <x-slot:foot>
        <x-panel.button variant="secondary" icon="fa fa-times" data-modal-close>{{ __('Cancel') }}</x-panel.button>
        <x-panel.button variant="primary" type="submit" icon="fa fa-cloud-download" form="importJsonForm" id="importJsonSubmitBtn">{{ __('Import Games') }}</x-panel.button>
    </x-slot:foot>
</x-panel.modal>

<script>
panelReady(function() {
    var textarea = document.getElementById('jsonDataInput');
    var msgDiv = document.getElementById('jsonValidationMsg');
    var words = {{ \Illuminate\Support\Js::from([
        'list' => __('JSON must be a non-empty array of game objects'),
        'fields' => __('Missing required fields in first object:'),
        'ready' => __('Games ready to import:'),
        'invalid' => __('Invalid JSON format: :error'),
    ]) }};

    function check(text) {
        var games;
        try {
            games = JSON.parse(text);
        } catch (e) {
            return ['danger', words.invalid.replace(':error', e.message)];
        }
        if (!Array.isArray(games) || games.length === 0) return ['danger', words.list];
        var missing = ['gameId', 'name', 'full_url'].filter(function(field) {
            return !games[0] || typeof games[0] !== 'object' || !(field in games[0]);
        });
        return missing.length ? ['danger', words.fields + ' ' + missing.join(', ')] : ['success', words.ready + ' ' + games.length];
    }

    if (textarea) {
        textarea.addEventListener('input', function() {
            var text = this.value.trim();
            msgDiv.hidden = text === '';
            if (text === '') return;
            var result = check(text);
            msgDiv.className = 'pnl-alert pnl-alert--' + result[0];
            msgDiv.textContent = result[1];
        });
    }

    var form = document.getElementById('importJsonForm');
    if (form) {
        form.addEventListener('submit', function() {
            var button = document.getElementById('importJsonSubmitBtn');
            button.disabled = true;
            button.classList.add('is-loading');
            button.setAttribute('aria-busy', 'true');
        });
    }
});
</script>
