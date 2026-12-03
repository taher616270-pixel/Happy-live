/// Assets owned by this feature (moved out of the base constants).
abstract final class LiveAssets {
  static String get emptyLive => "lib/src/features/live/assets/icons/empty_live.svg";
  static String get chatIcon => "lib/src/features/live/assets/icons/chat_icon.webp";

  /// The default picture of the "go live" icon of the home header (the panel's `live.home.start_live_broadcast`): the server keeps the same file; the header draws its own camera while none is uploaded.
  static String get startLiveBroadcast => "lib/src/features/live/assets/icons/start_live_broadcast.webp";
  /// The two drawings of the camera of the broadcast page's "go live" button (see [StartLiveIcon]): the coloured one and the single-colour one.
  static String get startLive => "lib/src/features/live/assets/icons/start_live.svg";
  static String get startLiveMono => "lib/src/features/live/assets/icons/start_live_mono.svg";
  static String get roomIntroMessageIcon => "lib/src/features/live/assets/icons/roomIntroMessageIcon.png";
  static String get roomRankBadge => "lib/src/features/live/assets/images/room_rank_badge.webp";
  static String get giftRoom => "lib/src/features/live/assets/icons/gift_room.svga";
  static String get giftIconNew => "lib/src/features/live/assets/icons/gift_room_new.svga";
  static String get exitRoomIcon => "lib/src/features/live/assets/icons/exit_room_icon.png";
  static String get reward => "lib/src/features/live/assets/icons/family_detail_reward_cup_ic.png";
  static String get profileGuildBackground => "lib/src/features/live/assets/icons/profile_ic_user_info_guild_bg.webp";
  static String get banFromLive => "lib/src/features/live/assets/icons/profile_ban_from_live.png";
  static String get dangerIcon => "lib/src/features/live/assets/icons/profile_danger_icon.png";
  static String get downArrow => "lib/src/features/live/assets/icons/profile_down-arrow.png";
  static String get downArrowNew => "lib/src/features/live/assets/icons/profile_down.png";
  static String get homeNew => "lib/src/features/live/assets/icons/profile_ic_user_info_home.webp";
  static String get infoIcon => "lib/src/features/live/assets/icons/profile_ic_user_info_operator.png";
  static String get mentionNew => "lib/src/features/live/assets/icons/profile_ic_user_info_at_user.webp";
  static String get messageNew => "lib/src/features/live/assets/icons/profile_ic_user_info_message.webp";
  static String get muteUser => "lib/src/features/live/assets/icons/profile_mute_user.png";
  static String get profileAddAttention => "lib/src/features/live/assets/icons/profile_ic_user_info_add_attention.webp";
  static String get profileAttentioned => "lib/src/features/live/assets/icons/profile_ic_user_info_attentioned.webp";
  static String get profileSendGift => "lib/src/features/live/assets/icons/profile_ic_user_info_send_gift.webp";
  static String get sendGiftIcon => "lib/src/features/live/assets/icons/profile_send_gift_live.png";
  static String get userAdmin => "lib/src/features/live/assets/icons/profile_user.png";
  static String get userBlock => "lib/src/features/live/assets/icons/profile_user-block.png";
  static String get heartCpProfile => "lib/src/features/live/assets/icons/profile_heart_cp_profile.png";
}
