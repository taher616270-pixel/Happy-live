import 'package:general/src/core/index.dart';

/// Assets owned by the room feature (moved out of the base constants).
abstract final class RoomAssets {
  static String get cinemaSideTabOn => "lib/src/features/room/assets/images/cinema_side_tab_on.png";
  static String get cinemaSideTabOff => "lib/src/features/room/assets/images/cinema_side_tab_off.png";
  static String get soundWave => "lib/src/features/room/assets/icons/sound_wave.png";
  static String get roomsIcon => "lib/src/features/room/assets/icons/rooms_192.webp";
  static String get emptyRooms => "lib/src/features/room/assets/icons/empty_rooms.svg";
  static String get snapyRegion => "lib/src/features/room/assets/icons/snapy_region.png";
  static String get snapyRank => "lib/src/features/room/assets/icons/snapy_rank.png";
  /// Naddy Star's own files (the customer's, as sent): the header picture of the home (a crop of their sign-in background, until they send the home's own) and the search glass.
  static String get naddyHeaderCrop => "lib/src/features/room/assets/icons/naddy_header_crop.webp";
  static String get naddySearch => "lib/src/features/room/assets/icons/naddy_search.webp";
  static String get naddyCardWealth => "lib/src/features/room/assets/icons/naddy_card_wealth.webp";
  static String get naddyCardCp => "lib/src/features/room/assets/icons/naddy_card_cp.webp";
  static String get naddyCardGames => "lib/src/features/room/assets/icons/naddy_card_games.webp";
  static String get naddyFrame1 => "lib/src/features/room/assets/icons/naddy_frame_1.webp";
  static String get naddyFrame2 => "lib/src/features/room/assets/icons/naddy_frame_2.webp";
  static String get naddyFrame3 => "lib/src/features/room/assets/icons/naddy_frame_3.webp";
  static String get naddyTop1 => "lib/src/features/room/assets/icons/naddy_top1.svga";
  static String get naddyTop2 => "lib/src/features/room/assets/icons/naddy_top2.svga";
  static String get naddyTop3 => "lib/src/features/room/assets/icons/naddy_top3.svga";
  static String get naddyFlame => "lib/src/features/room/assets/icons/naddy_flame.webp";
  static String get naddyOpenRoom => "lib/src/features/room/assets/icons/naddy_open_room.webp";
  static String get micoSearch => "lib/src/features/room/assets/icons/mico_search.webp";
  static String get micoRanking => "lib/src/features/room/assets/icons/mico_ranking.webp";
  static String get micoStartLive => "lib/src/features/room/assets/icons/mico_start_live.webp";
  static String get icHomeMagicIndicatorArrowSelect => "lib/src/features/room/assets/icons/ic_home_magic_indicator_arrow_select.webp";
  static String get icHomeMagicIndicatorArrowNormal => "lib/src/features/room/assets/icons/ic_home_magic_indicator_arrow_normal.webp";
  static String get icHomeItemAudio => "lib/src/features/room/assets/icons/ic_home_item_audio.webp";
  static String get usersIcon24 => "lib/src/features/room/assets/icons/icons8-users-24.png";
  static String get icStartLive => "lib/src/features/room/assets/icons/icon_start_live.webp";
  static String get grid1 => "lib/src/features/room/assets/images/top1room.svga";
  static String get grid2 => "lib/src/features/room/assets/images/top2room.svga";
  static String get grid3 => "lib/src/features/room/assets/images/top3room.svga";
  static String get agencyRoomProfileBG => "lib/src/features/room/assets/images/ic_user_info_guild_bg.webp";
  static String get roomProfileSendGift => "lib/src/features/room/assets/icons/ic_user_info_send_gift.webp";
  static String get roomProfileAddAttention =>
      "lib/src/features/room/assets/icons/ic_user_info_add_attention.webp";
  static String get roomProfileAttentioned =>
      "lib/src/features/room/assets/icons/ic_user_info_attentioned.webp";
  static String get heartCpProfile => "lib/src/features/room/assets/icons/heart_cp_profile.png";
  static String get sendGiftRoom => "lib/src/features/room/assets/icons/send_gift_room.png";
  static String get messageIcon => "lib/src/features/room/assets/icons/message-icon.png";
  static String get messageIconNew => "lib/src/features/room/assets/icons/message-icon.webp";
  static String get micOnIcon => "lib/src/features/room/assets/icons/mic_on.webp";
  static String get micOffIcon => "lib/src/features/room/assets/icons/mic_off.webp";
  static String get soundOnIcon => "lib/src/features/room/assets/icons/sound_on.webp";
  static String get soundOffIcon => "lib/src/features/room/assets/icons/sound_off.webp";
  static String get basicTool => "lib/src/features/room/assets/icons/basic_tool.png";
  static String get basicToolNew => "lib/src/features/room/assets/icons/basic_tool.webp";
  static String get banFromRoom => "lib/src/features/room/assets/icons/ban_from_room.png";
  static String get downArrow => "lib/src/features/room/assets/icons/down-arrow.png";
  static String get downArrowNew => "lib/src/features/room/assets/icons/down.png";
  static String get infoIcon => "lib/src/features/room/assets/icons/ic_user_info_operator.png";
  static String get yallowBanner => "assets/images/yallow_banner.svga";
  static String get clearChat => "lib/src/features/room/assets/icons/tool_icon_clear_on.png";
  static String get closeComments => "lib/src/features/room/assets/icons/close_moments.png";
  static String get effect => "lib/src/features/room/assets/icons/tool_icon_effects_on.png";
  // //mall
  static String get lockIcon => "lib/src/features/room/assets/icons/lock_icon.png";
  static String get lockRoomIcon => "lib/src/features/room/assets/icons/lock_room_icon.png";
  static String get shareRoom => "lib/src/features/room/assets/icons/share.png";
  static String get muteUser => "lib/src/features/room/assets/icons/mute_user.png";
  static String get volume => "lib/src/features/room/assets/icons/volume.png";
  static String get userBlock => "lib/src/features/room/assets/icons/user-block.png";
  static String get volumeOff => "lib/src/features/room/assets/icons/volume-off.png";
  static String get lockSeat => "lib/src/features/room/assets/icons/lock_seat.png";
  static String get miniRoomIcon => "lib/src/features/room/assets/icons/mini_room_icon.png";
  static String get micMode => "lib/src/features/room/assets/icons/mic_mode_icon.png";
  static String get admins => "lib/src/features/room/assets/icons/admins.png";
  static String get hideRoom => "lib/src/features/room/assets/icons/hide_room.png";
  static String get themeIcon => "lib/src/features/room/assets/icons/theme.png";
  static String get rich => "lib/src/features/room/assets/images/rich.webp";
  static String rankBase = "lib/src/features/room/assets/images/rank_base.webp";
  static String get mentionNew => "lib/src/features/room/assets/icons/ic_user_info_at_user.webp";
  static String get messageNew => "lib/src/features/room/assets/icons/ic_user_info_message.webp";
  static String get homeNew => "lib/src/features/room/assets/icons/ic_user_info_home.webp";
  static String get userAdmin => "lib/src/features/room/assets/icons/user.png";
  static String get helRoomRank1 => "lib/src/features/room/assets/icons/hel_room_rank_1.svga";
  static String get helRoomRank2 => "lib/src/features/room/assets/icons/hel_room_rank_2.svga";
  static String get helRoomRank3 => "lib/src/features/room/assets/icons/hel_room_rank_3.svga";
  static String get rpsGameIcon => "lib/src/features/room/assets/icons/rps_game_icon.png";
  static String get number12 => "lib/src/features/room/assets/icons/number-12.png";
  static String get gamesBar => "lib/src/features/room/assets/icons/games_bar.webp";
  static String get dices => "lib/src/features/room/assets/icons/dices.png";
  static String get chatIcon => "lib/src/features/room/assets/icons/chat_icon.webp";
  static String get roomIntroMessageIcon => "lib/src/features/room/assets/icons/roomIntroMessageIcon.png";
  static String get coinIcon => "lib/src/features/room/assets/icons/tiger_coin_icon.png";
  static String get dangerIcon => "lib/src/features/room/assets/icons/danger_icon.png";
  static String get charmRank2Frame => "lib/src/features/room/assets/images/hel_home_charm_rank_2.svga";
  static String get roomRank2Frame => "lib/src/features/room/assets/images/hel_home_room_rank_2.svga";
  static String get wealthRank2Frame => "lib/src/features/room/assets/images/hel_home_wealth_rank_2.svga";
  static String get roomRankBadge => "lib/src/features/room/assets/images/room_rank_badge.webp";
  static String get seat => "lib/src/features/room/assets/icons/seat.png";

  /// The host's empty chair of the party room: a gold disc with a crowned chair, drawn at the seat's diameter.
  /// The Star modes' seat art (one family, shared by Star 20, 30 and 40): the empty chair, the host's, the locked one, and the ring over a face.
  static String get exitRoomIcon => "lib/src/features/room/assets/icons/exit_room_icon.png";
  static String get reward => "lib/src/features/room/assets/icons/family_detail_reward_cup_ic.png";
}
