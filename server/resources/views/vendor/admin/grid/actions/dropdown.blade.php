{{-- The row actions of a grid (laravel-admin's kebab): the kit's menu. The actions keep their own markup (a link carrying the class and data-_key that the
     grid's scripts bind to); a divider separates the built-in actions from the ones a screen added, and the delete is set apart in the danger colour. --}}
<x-panel.menu :label="__('Actions')">
    @foreach ($default as $action)
        @if ($action instanceof \Encore\Admin\Grid\Actions\Delete)
            @unless ($loop->first)
                <hr>
            @endunless
            {!! str_replace("class='", "class='danger ", $action->render()) !!}
        @else
            {!! $action->render() !!}
        @endif
    @endforeach
    @if (! empty($custom))
        @if (! empty($default))
            <hr>
        @endif
        @foreach ($custom as $action)
            {!! $action->render() !!}
        @endforeach
    @endif
</x-panel.menu>

@yield('child')
