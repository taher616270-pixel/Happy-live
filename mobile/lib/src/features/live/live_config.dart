import 'package:general/src/components/payload_flag/payload_flag.dart';

/// The panel's switch for the live broadcasts (app-check `live_status`); the last answer is kept on the phone. Off until the server says so.
final PayloadFlag liveEnabled = PayloadFlag('live_status', 'is_show_live');

/// The panel's switch for sharing a live to friends in the app (app-check `is_share_with_friends`); off until the server says so.
final PayloadFlag shareWithFriends = PayloadFlag('is_share_with_friends', 'is_share_with_friends');
