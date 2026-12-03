{{-- One moment for the moderator (kit): the post, its pictures, the comments (each removable), the likes and, when the catalogue of gifts is there, the gifts. --}}
<x-panel.card :title="__('moment::admin.post')" icon="fa fa-picture-o">
    <x-slot:actions>
        <x-panel.button :href="admin_url('moments')" icon="fa fa-arrow-left">{{ __('moment::admin.back') }}</x-panel.button>
    </x-slot:actions>
    <x-panel.detail-list :columns="2" :items="[
        [__('Id'), $moment->id, 'id'],
        [__('moment::admin.author'), $moment->user?->name],
        [__('moment::admin.posted_at'), $moment->created_at, 'datetime'],
        [__('moment::admin.views'), $moment->views_count, 'number'],
        [__('moment::admin.comments'), $moment->comments->count(), 'number'],
        [__('moment::admin.likes'), $moment->likes->count(), 'number'],
        [__('Description'), $moment->description, 'long'],
    ]" />
</x-panel.card>

<x-panel.card :title="__('moment::admin.images')" icon="fa fa-image">
    @if ($moment->images->isEmpty())
        <x-panel.empty>{{ __('moment::admin.no_images') }}</x-panel.empty>
    @else
        <div class="pnl-thumbs">
            @foreach ($moment->images as $image)
                <x-panel.evidence-thumb :img="$image->image" :size="160" />
            @endforeach
        </div>
    @endif
</x-panel.card>

<x-panel.table :title="__('moment::admin.comments')">
    @if ($moment->comments->isEmpty())
        <x-panel.empty>{{ __('moment::admin.no_comments') }}</x-panel.empty>
    @else
        <table class="pnl-table">
            <thead>
                <tr>
                    <th>{{ __('moment::admin.author') }}</th>
                    <th>{{ __('moment::admin.comment') }}</th>
                    <th>{{ __('moment::admin.posted_at') }}</th>
                    @if ($canDelete)<th></th>@endif
                </tr>
            </thead>
            <tbody>
                @foreach ($moment->comments as $comment)
                    <tr>
                        <td data-label="{{ __('moment::admin.author') }}"><x-panel.user-cell :user="$comment->user" :href="admin_url('users/' . $comment->user_id)" :uid="$comment->user?->uid" /></td>
                        <td data-label="{{ __('moment::admin.comment') }}">{{ $comment->comment }}</td>
                        <td data-label="{{ __('moment::admin.posted_at') }}">{!! \App\Admin\Support\KitDate::html($comment->created_at) !!}</td>
                        @if ($canDelete)
                            <td>
                                <form method="POST" action="{{ route('admin.delete-moment-comment', ['moment_id' => $moment->id, 'comment_id' => $comment->id]) }}" data-confirm="{{ __('moment::admin.confirm_delete_comment') }}">
                                    @csrf
                                    <x-panel.button variant="danger" size="sm" type="submit" data-busy>{{ __('moment::admin.delete_comment') }}</x-panel.button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-panel.table>

<x-panel.table :title="__('moment::admin.likes')">
    @if ($moment->likes->isEmpty())
        <x-panel.empty>{{ __('moment::admin.no_likes') }}</x-panel.empty>
    @else
        <table class="pnl-table">
            <thead>
                <tr>
                    <th>{{ __('moment::admin.author') }}</th>
                    <th>{{ __('moment::admin.posted_at') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($moment->likes as $like)
                    <tr>
                        <td data-label="{{ __('moment::admin.author') }}"><x-panel.user-cell :user="$like->user" :href="admin_url('users/' . $like->user_id)" :uid="$like->user?->uid" /></td>
                        <td data-label="{{ __('moment::admin.posted_at') }}">{!! \App\Admin\Support\KitDate::html($like->created_at) !!}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-panel.table>

@if ($gifts !== null)
    <x-panel.table :title="__('moment::admin.gifts')">
        @if ($gifts->isEmpty())
            <x-panel.empty>{{ __('moment::admin.no_gifts') }}</x-panel.empty>
        @else
            <table class="pnl-table">
                <thead>
                    <tr>
                        <th>{{ __('moment::admin.gift') }}</th>
                        <th>{{ __('moment::admin.quantity') }}</th>
                        <th>{{ __('moment::admin.sender') }}</th>
                        <th>{{ __('moment::admin.posted_at') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($gifts as $gift)
                        <tr>
                            <td data-label="{{ __('moment::admin.gift') }}"><x-panel.evidence-thumb :img="$gift->gift_img" :size="40" /> {{ $gift->gift_name }}</td>
                            <td data-label="{{ __('moment::admin.quantity') }}"><bdi dir="ltr">{{ $gift->num }}</bdi></td>
                            <td data-label="{{ __('moment::admin.sender') }}"><x-panel.user-cell :user="$gift->user" :href="admin_url('users/' . $gift->user_id)" :uid="$gift->user?->uid" /></td>
                            <td data-label="{{ __('moment::admin.posted_at') }}">{!! \App\Admin\Support\KitDate::html($gift->created_at) !!}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-panel.table>
@endif
