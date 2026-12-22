@if($action === 'create')
    <span class="op-badge tone-create"><i class="bx bx-plus"></i> CREATE</span>
@elseif($action === 'update')
    <span class="op-badge tone-update"><i class="bx bx-sync"></i> UPDATE</span>
@elseif($action === 'restore')
    <span class="op-badge tone-restore"><i class="bx bx-revision"></i> RESTORE</span>
@elseif($action === 'delete')
    <span class="op-badge tone-delete"><i class="bx bx-trash"></i> DELETE</span>
@elseif($action === 'delete_blocked')
    <span class="op-badge tone-delete-blocked"><i class="bx bx-block"></i> DELETE BLOCKED</span>
@elseif($action === 'duplicate')
    <span class="op-badge tone-duplicate"><i class="bx bx-copy-alt"></i> SIMILAR MATCH</span>
@elseif($action === 'omitted')
    <span class="op-badge tone-omitted"><i class="bx bx-hide"></i> OMITTED</span>
@elseif($action === 'unchanged')
    <span class="op-badge tone-unchanged"><i class="bx bx-check"></i> NO CHANGE</span>
@elseif($action === 'error')
    <span class="op-badge tone-error"><i class="bx bx-x"></i> ERROR</span>
@endif
