<li class="dd-item" data-id="{{ $branch[$keyName] }}">
    <div class="dd-handle">
        {!! $branchCallback($branch) !!}
        <span class="pnl-tree__actions dd-nodrag">
            <a href="{{ url("$path/$branch[$keyName]/edit") }}" aria-label="{{ __('Edit') }}"><i class="fa fa-edit" aria-hidden="true"></i></a>
            <a href="javascript:void(0);" data-id="{{ $branch[$keyName] }}" class="tree_branch_delete" aria-label="{{ __('Delete') }}"><i class="fa fa-trash" aria-hidden="true"></i></a>
        </span>
    </div>
    @if(isset($branch['children']))
    <ol class="dd-list">
        @foreach($branch['children'] as $branch)
            @include($branchView, $branch)
        @endforeach
    </ol>
    @endif
</li>
