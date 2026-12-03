@php
    $labels = [
        'image' => [__('Pictures'), __('JPG and PNG pictures')],
        'gif' => [__('GIF'), __('Animated GIF pictures')],
        'video' => [__('Videos'), __('MP4 videos')],
        'audio' => [__('Audio'), __('MP3 and WAV sound files and voice messages')],
        'pdf' => [__('PDF files'), __('PDF documents')],
    ];
@endphp
<form action="{{ url('admin/chat-limits/media') }}" method="POST">
    @csrf
    <input type="hidden" name="redirect_to" value="{{ request()->fullUrl() }}">
    <x-panel.form-section :title="__('Allowed file types')" icon="fas fa-photo-video" :columns="1">
        @foreach ($labels as $kind => [$title, $hint])
            <x-panel.switch-item :id="'chat-media-' . $kind" name="kinds[]" :value="$kind" :label="$title" :description="$hint" :checked="in_array($kind, $allowedKinds, true)" />
        @endforeach
    </x-panel.form-section>
    <x-panel.form-section :title="__('Largest size')" icon="fas fa-weight-hanging" :columns="2">
        <x-panel.field :label="__('Largest file (MB)')" for="max_file_mb" :hint="__('Pictures, GIFs, audio and PDF files')" :error="$errors->first('max_file_mb')">
            <input type="number" min="1" max="{{ $maxMb }}" id="max_file_mb" name="max_file_mb" value="{{ old('max_file_mb', $fileMb) }}" class="pnl-input" dir="ltr">
        </x-panel.field>
        <x-panel.field :label="__('Largest video (MB)')" for="max_video_mb" :hint="__('The upload limit of the server may be lower')" :error="$errors->first('max_video_mb')">
            <input type="number" min="1" max="{{ $maxMb }}" id="max_video_mb" name="max_video_mb" value="{{ old('max_video_mb', $videoMb) }}" class="pnl-input" dir="ltr">
        </x-panel.field>
    </x-panel.form-section>
    <x-panel.form-section :title="__('Link previews')" icon="fas fa-link" :columns="1">
        <input type="hidden" name="link_preview" value="0">
        <x-panel.switch-item id="chat-link-preview" name="link_preview" value="1" :label="__('Show a card for the link in a message')" :description="__('The server opens the first link of a message, reads its title and picture and keeps them in the message. Off: links are sent as plain text and the server opens nothing')" :checked="$linkPreview" />
    </x-panel.form-section>
    <x-panel.form-section :title="__('Editing messages')" icon="fas fa-pen" :columns="1">
        <x-panel.field :label="__('Minutes a message can be edited')" for="edit_window_minutes" :hint="__('The writer of a message in a private chat can change its text for this many minutes after sending it; the other person sees the change at once and the message is marked Edited. 0 turns editing off')" :error="$errors->first('edit_window_minutes')">
            <input type="number" min="0" max="{{ \Modules\Chat\Support\MessageEdit::CEILING_MINUTES }}" id="edit_window_minutes" name="edit_window_minutes" value="{{ old('edit_window_minutes', $editWindow) }}" class="pnl-input" dir="ltr">
        </x-panel.field>
    </x-panel.form-section>
    <x-panel.form-section :title="__('Forwarding')" icon="fas fa-share" :columns="1">
        <x-panel.field :label="__('Forwards per minute')" for="forward_per_minute" :hint="__('The most messages one person can forward in a minute. Each forward copies the files, so it is limited on its own')" :error="$errors->first('forward_per_minute')">
            <input type="number" min="1" max="{{ \Modules\Chat\Support\ForwardLimit::MAX }}" id="forward_per_minute" name="forward_per_minute" value="{{ old('forward_per_minute', $forwardPerMinute) }}" class="pnl-input" dir="ltr">
        </x-panel.field>
        <x-slot:foot><button type="submit" class="pnl-btn pnl-btn--primary">{{ __('Save Settings') }}</button></x-slot:foot>
    </x-panel.form-section>
</form>
