<?php

namespace Modules\VoiceRooms\Admin\Controllers\Concerns;

use Encore\Admin\Facades\Admin;

/**
 * The confirm-pin modal of the room grids (the admin's /rooms and /live-rooms drew the same modal from three copies of this method).
 */
trait PinRoomModalScript
{
    protected function setupPinModalScript()
    {
        $token = csrf_token();

        $confirm = __('Confirm Pin Room');
        $doyouwant = __('Do you want to pin this room to the top?');
        $confirm = __('Confirm');
        $cancel  = __('admin.cancel');
        Admin::html(<<<HTML
            <div class="modal fade" id="pinRoomModal" tabindex="-1" role="dialog">
                <div class="modal-dialog" role="document">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">{$confirm}</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body">
                            <p>{$doyouwant}</p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="pnl-btn pnl-btn--secondary" data-dismiss="modal">{$cancel}</button>
                            <button type="button" class="pnl-btn pnl-btn--primary confirm-pin">{$confirm}</button>
                        </div>
                    </div>
                </div>
            </div>

            <script>
            $(document).ready(function() {
                var currentRoomId = null;
                var currentBtn = null;

                $('.pin-room-btn').click(function() {
                    currentRoomId = $(this).data('room');
                    currentBtn = $(this);
                    var isPinned = $(this).data('pinned') === 'true';

                    if (isPinned) {
                        // If already pinned, unpin immediately without confirmation
                        updatePinStatus(currentRoomId, false);
                    } else {
                        // Show confirmation modal for pinning
                        $('#pinRoomModal').modal('show');
                    }
                });

                $('.confirm-pin').click(function() {
                    $('#pinRoomModal').modal('hide');
                    updatePinStatus(currentRoomId, true);
                });

                function updatePinStatus(roomId, pin) {
                    $.ajax({
                        url: '/admin/rooms/' + roomId + '/update-pin-status',
                        type: 'POST',
                        data: {
                            pin: pin ? 1 : 0,
                            _token: '{$token}',
                            _method: 'PUT'
                        },
                        success: function(response) {
                            if (response.success) {
                                // Update button appearance without reloading
                                currentBtn.data('pinned', pin ? 'true' : 'false');
                                currentBtn.find('i')
                                    .toggleClass('fa-thumb-tack', !pin)
                                    .toggleClass('fa-check-circle', pin)
                                    .parent()
                                    .toggleClass('text-muted', !pin)
                                    .toggleClass('text-success', pin);

                                // Show success message
                                toastr.success(response.message);

                                // If you want to refresh the grid instead of updating just the button:
                                // $.admin.reload();
                            } else {
                                toastr.error(response.message || 'Operation failed');
                            }
                        },
                        error: function() {
                            toastr.error('Request failed');
                        }
                    });
                }
            });
            </script>
            HTML);
    }
}
