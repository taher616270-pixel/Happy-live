/// A drop-in voice-room UI kit for Flutter on the UTD Stream engine: `UTDAudioRoom` (a finished room screen), `UTDRoomController`
/// (the headless room: seats, members, chat, microphone, recovery), the slots that let your app draw its own seats, messages,
/// member rows and page layers, and the theme and strings to restyle everything else. It runs on `utd_stream_sdk`.
library;

export 'src/api/utd_api_client.dart';
export 'src/api/token_api.dart';
export 'src/core/token_source.dart' show UTDTokenRequest, UTDTokenProvider;
export 'src/api/seat_api.dart';
export 'src/api/speaker_api.dart';
export 'src/api/ban_api.dart';
export 'src/api/role_api.dart';
export 'src/api/comment_api.dart';

export 'src/core/chat_ban.dart' show UTDChatBanList;
export 'src/core/attribute_keys.dart';
export 'src/core/constants.dart';
export 'src/core/connection_state.dart';
export 'src/core/permission_prompt.dart' show UTDPermissionRequester;
export 'src/core/reconnect_policy.dart';
export 'package:utd_stream_sdk/utd_stream_sdk.dart' show UTDReconnectSchedule, UTDForegroundServiceConfig;
export 'src/core/sync_manager.dart';

export 'src/models/seat_model.dart';
export 'src/models/ban_model.dart';
export 'src/models/role_model.dart';
export 'src/models/data_frame.dart';
export 'src/models/participant_model.dart';
export 'src/models/room_config.dart';
export 'src/models/room_mode.dart';
export 'src/models/seat_layout.dart';
export 'src/models/chat_message.dart';
export 'src/models/minimize_config.dart';

export 'src/controller/utd_room_controller.dart';
export 'src/controller/music_controller.dart' show UTDMusicController;
export 'src/controller/seat_controller.dart';
export 'src/controller/seat_error.dart';
export 'src/core/seat_failure.dart' show utdMayPromptForPermission;
export 'src/controller/media_controller.dart';
export 'src/controller/chat_controller.dart';

export 'src/theme/utd_room_theme.dart';
export 'src/theme/utd_room_strings.dart';
export 'src/theme/utd_room_scope.dart';
export 'src/models/slots.dart';

export 'src/messaging/message_router.dart';
export 'src/messaging/message_batcher.dart';

export 'src/widgets/utd_audio_room.dart';
export 'src/widgets/default_room_header.dart';
export 'src/models/room_action.dart';
export 'src/widgets/seat_grid.dart';
export 'src/widgets/seat_widget.dart';
export 'src/widgets/controls_bar.dart';
export 'src/widgets/default_controls_bar.dart';
export 'src/widgets/default_avatar.dart';
export 'src/widgets/default_connect_error.dart';
export 'src/widgets/speaking_ring.dart';
export 'src/widgets/message_input_sheet.dart';
export 'src/widgets/mini_overlay.dart';
export 'src/widgets/pip_view.dart';

export 'src/widgets/sheets/utd_sheet.dart';
export 'src/widgets/sheets/seat_tap_decision.dart';
export 'src/widgets/sheets/seat_action_sheet.dart';
export 'src/widgets/sheets/member_row.dart';
export 'src/widgets/sheets/member_list_sheet.dart';
export 'src/widgets/sheets/request_queue_sheet.dart';
export 'src/widgets/sheets/invite_to_speak_sheet.dart';
export 'src/widgets/sheets/ban_management_sheet.dart';

export 'src/minimizing/mini_overlay_machine.dart';
export 'src/minimizing/mini_overlay_data.dart';
export 'src/minimizing/minimize_controller.dart';
export 'src/minimizing/mini_overlay_page.dart';
export 'src/minimizing/pip_controller.dart';
