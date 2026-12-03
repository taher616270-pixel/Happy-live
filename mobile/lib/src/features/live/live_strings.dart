
/// Strings owned by the live feature (moved out of the base constants).
abstract final class LiveStrings {
  static const String liveEndedTitle = "The live stream has ended";
  static const String live = "Live";
  static const String noLiveBroadcastsTitle = "No live broadcast right now";
  static const String goLiveNowLabel = "Go live now";
  static const String permLockSeats = 'Lock/unlock seats';
  static const String permBanUsers = 'Ban users';
  static const String permPlayMusic = 'Play music';
  static const String permManageRequests = 'Manage requests';
  static const String permManageMessages = 'Manage chat';
  static const String permInviteToMic = 'Invite to mic/stage';
  static const String kickedFromRoomTitle = "You were kicked from this room";

  static const String noRoomsMsg =
      "We couldn't find any rooms. Please try again later.";
  static const String noRooms = "No available rooms !!";
  static const String kickedForMinutes = "You were kicked from this broadcast for {minutes} minutes";
  static const String bannedFromBroadcast = "You were banned from this broadcast";
  static const String kickedFromRoomForMinutes =
      "You have been kicked out of this room for {duration} minutes";
  static const String roomDeleted = 'Room Deleted';
  static const String youAreRemovedFromRoomAdmins =
      'You are removed from room admins';
  static const String amazingRoom = "Amazing Room!";
  static const String permBackground = 'Change room background';
  static const String permKickFromRoom = 'Kick from room/broadcast';
  static const String userEnteredRoom = "{name} Entered the room";
  static const String unableToShare = "Unable to share this reel.";
  static const String noLiveBroadcastsSubtitle =
      "When someone starts broadcasting it will appear here";
  static const String follow = "Follow";
  static const String trend = "Trend";
  static const String global = "Global";
  static const String following = "Following";
  static const String followers = "Followers";
  static const String friends = "Friends";
  static const String chatTab = "Chat";
  static const String switchCamera = "Switch camera";
  static const String myRoom = "My Room";
  static const String addAdminsNow = "Add admins now";
  static const String streamSettings = "Stream settings";
  static const String streamNameLabel = "Stream name";
  static const String streamIntro = "Stream intro";
  static const String streamOwner = "Stream host";
  static const String viewersLabel = "Viewers";
  static const String shareLiveTitle = "Share live stream";
  static const String externalShare = "Share externally";
  static const String liveAudienceNow = "In the stream now";
  static const String noUsers = "No available users !!";
  static const String endLiveTitle = "End Live Stream";
  static const String endLiveMsg =
      "Do you want to end your live stream now? All viewers will leave once it ends.";
  static const String audioRoom = "Audio Room";
  // Language-sweep additions (2026-08-24): text that was hardcoded ar/en (or
  // ar/en/tr/ur with hi as a silent catch-all, leaving id with the wrong
  // language) directly at the call site instead of going through the
  // translation system. Moved here so every supported language — including
  // the ones the hardcoded version skipped — actually gets one.
  static const String defaultLiveTitleWithName = "{name}'s live";
  static const String introDialogTitle = "Broadcast intro";
  static const String introHint = "e.g. Welcome everyone, come on in...";
  static const String flipCameraLabel = "Flip";
  static const String startGoLiveButton = "Go LIVE";
  static const String introLabel = "Intro";
  static const String liveStreamNameHint = "Live stream name...";
  static const String typeHereHint = "Type here...";
  static const String sayHere = "Say something...";
  static const String chatLikedLive = "liked this live ❤️";
  static const String chatSharedLive = "shared this live 📤✨";
  static const String chatFollowedLive = "followed the live ⭐";
  static const String chatHostAwayLive = "left the live briefly";
  static const String chatHostBackLive = "returned to the live";
  static const String sendMessage = "Send Message";
  static const String allSeats = 'All Seats';
  static const String liveManager = 'Live Manager';
  static const String exit = "Exit";
  static const String noAdminsLive = "No admins in live now !!";
  static const String gift = "Gift";

  /// The tile of the lucky box in the tools sheet. The key is the lucky box feature's own (its Arabic is in that feature's texts); the tile is
  /// drawn only while that feature's switch is open, so the text is there whenever the tile is.
  static const String luckyBox = "Lucky Box";
  static const String games = "Games";
  static const String adminsTool = "Admins";
  static const String addAdmin = "Add Admin";
  static const String removeAdmin = "Remove Admin";
  static const String goLive = "Go Live";
  static const String likes = "Likes";
  static const String roomDescription = "Room intro";
  static const String liveServiceUnavailable =
      "There's a problem with the live service. You can browse and send gifts, but audio/video isn't available — please contact technical support.";
  static const String setAsAdministrator = "set as administrator";
  static const String removedAsAdministrator = "removed as administrator";
  static const String chatSendGiftLine =
      "{count} x Send a gift its value {price} to {name}";
  static const String chatSendLuckyGiftLine =
      "{count} x Send a lucky gift its value {price} to {name}";
  // The profile card of a person in the broadcast.
  static const String adminAssigned = "Admin assigned";
  static const String error = "Error";
  static const String followings = "Followings";
  static const String kick = "Kick";
  static const String muteUser = "Mute User";
  static const String oneMin = '1 minute';
  static const String profile = "Profile";
  static const String received = "Received";
  static const String sendGift = "Send Gift";
  static const String sixtyMin = '60 minute';
  static const String taAtLabel = "Ta@";
  static const String tenMin = '10 minute';
  static const String thirtyMin = '30 minute';
  static const String threeMin = '3 minute';
  static const String twenyFourMin = '24 hour';
  static const String unMuteUser = "UnMute User";
  static const String warningRemoveAdmin = 'This admin if you ban him we remove from room admins too';
  static const String leaveSeat = "Leave Seat";
  static const String userKicked = "User kicked";
  static const String ban = "Ban";
  static const String banConfirm = "Ban this person from the broadcast? He cannot come back until you lift the ban.";
  static const String userBanned = "User banned";
  static const String bannedUsers = "Banned users";
  static const String noBannedUsers = "Nobody is banned from this broadcast";
  static const String unban = "Unban";
  static const String userUnbanned = "Ban lifted";
  static const String userMuted = "User muted";
  static const String userUnmuted = "User unmuted";
  static const String message = 'Message';
  static const String new_ = "New";
  static const String stream = "✨ Stream";
  static const String bannedForHours = "For {duration} hours";
  static const String bannedFromWriting = "You're banned from writing";
  static const String adminPermissionsTitleWithName =
      'Admin permissions — "{name}"';
  static const String allPermissionsLabel = "All permissions";
  static const String permRemoveFromMic = 'Remove from mic/stage';
  static const String permMuteUsers = 'Mute users';
  static const String reportFunctionalProblem = "Function Problem";
  static const String reportSuggestion = "Suggestion";
  static const String reportRecharge = "Recharge";
  static const String reportOther = "Other";
  static const String reportTitle = "Report";
  static const String reportEnterDetails = "Please enter your full details";
  static const String reportTooShort = "Your Description Less Than 10 Char";
  static const String reportDescription = "Description";
  static const String reportHint =
      "Your feedback helps us improve. While we may not be able to respond to every message, we truly appreciate your input. Thank you for your understanding!";
  static const String reportScreenshot = "Screenshot";
  static const String reportSend = "Send";
}
