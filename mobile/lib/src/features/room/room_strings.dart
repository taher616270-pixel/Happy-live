import 'package:general/src/core/index.dart';


/// Strings owned by the room feature (moved out of the base constants).
abstract final class RoomStrings {
  static const String discover = "Discover";
  static const String live = "Live";
  static const String permLockSeats = 'Lock/unlock seats';
  static const String permBanUsers = 'Ban users';
  static const String permPlayMusic = 'Play music';
  static const String permManageRequests = 'Manage requests';
  static const String permManageMessages = 'Manage chat';
  static const String permInviteToMic = 'Invite to mic/stage';
  static const String room = "Room";
  static const String reportFunctionProblem = "Function Problem";
  static const String reportSuggestion = "Suggestion";
  static const String reportRecharge = "Recharge";
  static const String kickedFromRoomTitle = "You were kicked from this room";
  static const String kickedForMinutes = "You were kicked from this room for {minutes} minutes";
  static const String bannedFromRoom = "You were banned from this room";
  static const String liveBroadcast = 'Live broadcast';
  static const String goToRoomQuestion =
      'Do you want to go to the room «{name}»?';
  static const String goToRoomQuestionNoName =
      'Do you want to go to the room?';
  static const String goToLiveQuestion =
      'Do you want to go to the live broadcast «{name}»?';
  static const String goToLiveQuestionNoName =
      'Do you want to go to the live broadcast?';
  static const String multiPk = "✨ Multi-PK";

  static const String createRoom = "Create Room";
  static const String noRoomsMsg =
      "We couldn't find any rooms. Please try again later.";
  static const String noRooms = "No available rooms !!";
  static const String noRoomsNow = "No rooms now";
  static const String liveNow = "Live now";
  static const String myRoomBadge = "My room";
  static const String membersInRoom = "{count} in the room";
  static const String enterTheRoom = "Enter the room";
  static const String openTheRoom = "Open the room";
  static const String noRoomYet = "You have no room yet";
  static const String noRoomYetSub = "Create your room and invite your friends";
  static const String createMyRoom = "Create my room";
  static const String friendsRoomsNow = "Your friends' rooms now";
  static const String followingRoomsNow = "Rooms of the people you follow now";
  static const String newestRooms = "Newest rooms";
  static const String roomOwnerLine = "Room owner: {name}";
  static const String listenersCount = "{count} listeners";
  static const String exploreRooms = "Explore rooms";
  static const String enterShort = "Enter";
  static const String noRoomsOfFriends = "No rooms of your friends now";
  static const String noRoomsOfFollowing = "No rooms of the people you follow now";
  static const String noNewRooms = "No new rooms now";
  static const String newest = "New rooms";
  static const String noRoomsHereSub = "They will appear here when they open";
  static const String startLive = "Start a live";
  static const String noRoomsNowSub = "Rooms will appear here when they open";
  static const String kickedFromRoomForMinutes =
      "You have been kicked out of this room for {duration} minutes";
  static const String roomDeleted = 'Room Deleted';
  static const String youAreRemovedFromRoomAdmins =
      'You are removed from room admins';
  static const String amazingRoom = "Amazing Room!";
  static const String permBackground = 'Change room background';
  static const String permKickFromRoom = 'Kick from room/broadcast';
  static const String userEnteredRoom = "{name} Entered the room";
  static const String countryLabel = " Country";
  static const String unableToShare = "Unable to share this reel.";
  static const String friends_ = "✨ Friends";
  static const String follow = "Follow";
  static const String following = "Following";
  static const String followers = "Followers";
  static const String friends = "Friends";
  static const String youWillSpend = 'You will spend';
  static const String youWillSpendAmount = 'You will spend: {amount}';
  static const String saySomething = 'Say something...';
  static const String audio = 'Audio';
  static const String spendEachMessageCosts = 'Each message costs {amount} coins';
  static const String chatTab = "Chat";
  static const String unMuteUser = "UnMute User";
  static const String wesam = 'Medal';
  static const String enterSecretNumber =
      'No new participants will be able to join.';
  static const String roomManager = 'Room Manager';
  static const String diceGame = "Dice";
  static const String muteUser = "Mute User";
  static const String inviteFriend = "Invite friends turn on the mic";
  static const String invitationToMic = "Invitation to mic";
  static const String lockComments = "Lock Comments";
  static const String showChatTabs = "Show chat tabs";
  static const String showChatTabsHint =
      "All, Chat, Games and Gifts filters above the room chat. Hidden by default.";
  static const String gifts = "Gifts";
  static const String unlockComments = "Unlock Comments";
  static const String basicTools = "Basic Tools";
  static const String unLockRoom = "UnLock Room";
  static const String unLockRoomMsg =
      "remove password from this room.by unlock room  any user can enter this room ";
  static const String effect = "Effect";
  static const String minimize = "Minimize";
  static const String roomInformation = "Room Information";
  static const String addInfoRoomSubtitle = 'Please choose your room image';
  static const String profile = "Profile";
  static const String noAdmins = "No admins in room now !!";
  static const String noAdminsEmptySubTitle =
      "No admins in room now please try again later...";
  static const String noAdminsEmptySubTitleLive =
      "No admins in live now please try again later...";
  static const String thirtyMin = '30 minute';
  static const String sixtyMin = '60 minute';
  static const String twenyFourMin = '24 hour';
  // Timed-kick durations (طرد) — ordered low→high.
  static const String oneMin = '1 minute';
  static const String threeMin = '3 minute';
  static const String tenMin = '10 minute';
  // Timed kick (طرد): removes for a duration; room stays in the target's home.
  static const String kick = "Kick";
  static const String userKicked = "User kicked";
  static const String adminAssigned = "Admin assigned";
  // UTD-Stream Engine ban feature
  static const String bannedUsers = "Banned Users";
  static const String permanent = "Permanent";
  static const String minutesLeft = "{minutes} min left";
  static const String userUnbanned = "Ban removed";
  static const String noBannedUsers = "No banned users";
  // UTD-Stream Engine mute feature
  static const String userMuted = "User muted";
  static const String userUnmuted = "User unmuted";
  static const String blockGift = "Block gift's effects";
  static const String giftEffect =
      "After stopping, gifts sent by others will not appear.";
  static const String entriesEffect =
      "After stopping, you will not see other users' entries.";
  static const String bannersEffect =
      "After stopping, you will not see gift banners sent by other users.";
  static const String bannersEffectAlert =
      "*which may cause you to miss important announcements or offers. Please choose carefully.";
  static const String banners = "Banners";
  static const String passwordShouldBe6 = "Password should be 6 numbers";
  static const String unExpectedError = "Un Expected Error";
  static const String enter = "Enter";
  static const String enterRoomPassword = "Enter Password 1-6";
  static const String denied = 'Denied';
  static const String onlineUser = "Online User";
  static const String moreRooms = "More Rooms";
  static const String moreLives = "More Live Streams";
  static const String noLivesMsg = "Try again later";
  static const String areYouSureDeleteChat =
      "Are you sure do you want delete Chat";
  static const String gameType = "gameType";
  static const String rps = "RPS";
  static const String luckyNumGame = "Lucky Number";
  /// The tile of the lucky box in the tools sheet; its Arabic is in the lucky box feature's own texts.
  static const String luckyBox = "Lucky Box";
  static const String enterRoomIntro = "Please enter the room intro";
  static const String roomNotice = "Room Notice";
  static const String roomName = "Room Name";
  static const String enterRoomName = "Please enter the room name";
  static const String hideRoom = "Hide Room";
  static const String showRoom = "Show Room";
  static const String cleanComments = "Clear Comments";
  static const String lockRoom = "Lock Room";
  static const String lockRoomDialog = "Do you want to lock the room?";
  static const String unlockRoom = "Unlock Room";
  static const String roomBackground = "Room background";
  static const String seatTool = "Seat";
  static const String choosePreferableMicMode = "Choose preferable mic mode";
  static const String micMode = "Mic Mode";
  /// Shown when a room connected while the app was in the background: the
  /// media session may never have opened, and the room would otherwise look
  /// perfectly healthy while carrying no audio at all.
  static const String roomAudioMayBeSilent =
      "Sound may not be working in this room. Leave and enter again.";
  static const String takeOnSeat = "Take On Seat";
  static const String switchSeat = "Switch Seat";
  static const String leaveSeat = "Leave Seat";
  static const String lockSeat = "Lock Seat";
  static const String unLockSeat = "UnLock Seat";
  static const String micRequestSent = "Your request to join the mic was sent to the host";
  static const String couldNotTakeSeat = "Could not take the seat";

  /// Said when the server refused the layout the host had just set up (it was switched off meanwhile): the seats went back to the layout the room had.
  static const String layoutNotAvailable = "This layout is not available any more. The room went back to its previous layout.";
  static const String connectingToRoom = "Connecting...";

  /// The bar while the kit gets the connection back (it keeps trying for up to 20 minutes).
  static const String reconnecting = "Reconnecting...";

  /// Said once when the connection came back and the seat the user held is not theirs any more (the kit's `onSeatLost`).
  static const String seatLostReleased = "Your seat was released while the connection was down. Tap a seat to take one again.";
  static const String seatLostTaken = "Someone else took your seat while the connection was down.";
  /// Said when the user refused the microphone: the kit does not take the seat without it (its `onError` code `mic_permission_denied`).
  static const String micDeniedSeat = "The microphone is needed to take a seat. Allow it in the app settings and try again.";
  static const String openSettings = "Open settings";
  static const String showDetails = "Show user details";
  static const String turnOffSound = "Turn off sound";
  static const String turnOnSound = "Turn on sound";
  static const String cpRelationship = "CP Relationship";
  static const String uploadCover = "Upload cover";
  static const String roomNotAvailable =
      "Rooms are temporarily disabled, contact the administration";
  static const String selectRoomTyp = "Select Room type";
  static const String warningRemoveAdmin =
      'This admin if you ban him we remove from room admins too';
  static const String createRoomDefult = "Create room";
  static const String createRoomWillCostValue =
      "Create room will cost ({coins})";
  static const String noLabel = "NO";
  static const String taAtLabel = "Ta@";
  static const String failedToSendInvitation = "Failed to send invitation";
  static const String invitationToMicSeat = "Invitation to mic #{seat}";
  static const String invitedToStageWithName =
      "{name} invited you to join the stage";
  static const String sendMessage = "Send Message";
  static const String allSeats = 'All Seats';
  static const String liveManager = 'Live Manager';
  static const String invite = "Invite";
  static const String exit = "Exit";
  static const String noAdminsLive = "No admins in live now !!";
  static const String daily = "Daily";
  static const String weekly = "Weekly";
  static const String wealth = "Wealth";
  static const String charm = "Charm";
  static const String monthly = "Monthly";
  static const String gift = "Gift";
  static const String sendGift = "Send Gift";
  static const String entries = "Entries";
  static const String games = "Games";
  static const String followings = "Followings";
  static const String error = "Error";
  static const String owner = "Owner";
  static const String adminsTool = "Admins";
  static const String addAdmin = "Add Admin";
  static const String removeAdmin = "Remove Admin";
  static const String received = "Received";
  static const String enterUserID = "Enter User ID";
  static const String done = "Done";
  static const String accept = 'Accept';
  static const String noUsersToday = "No leading users for today so far!";
  static const String noUsersWeekly = "No leading users this week so far!";
  static const String noUsersMonthly = "No leading users this month so far!";
  static const String noUsersTodayMsg =
      "The leaderboard will update as more users join!";
  static const String noUsersWeeklyMsg =
      "The weekly leaderboard will update shortly!";
  static const String noUsersMonthlyMsg =
      "The monthly leaderboard is updating—check back soon!";
  static const String noLives = "No live streams right now !!";
  static const String goLive = "Go Live";
  static const String roomDescription = "Room intro";
  static const String createYourRoom = "Create my room";
  static const String pleaseCheckInternet =
      "Please check your internet connection";
  static const String engineUnavailableTitle = "Can't connect to the audio right now";
  static const String engineUnavailableSub = "The room is open: you can look around and send gifts. Try again when you want the audio.";
  static const String engineRetry = "Try again";
  static const String engineNeedsConnection = "This needs the audio connection, which is not available right now.";
  static const String engineBarWrite = "Write a message";
  static const String liveServiceUnavailable =
      "There's a problem with the live service. You can browse and send gifts, but audio/video isn't available — please contact technical support.";
  static const String go = "Go ";
  static const String noFriends = "No friends found";
  static const String roomLevel = "Room Level";
  static const String internetConnection =
      'No internet connection. Please check your network settings';
  static const String setAsAdministrator = "set as administrator";
  static const String removedAsAdministrator = "removed as administrator";
  static const String chatSendGiftLine =
      "{count} x Send a gift its value {price} to {name}";
  static const String chatSendLuckyGiftLine =
      "{count} x Send a lucky gift its value {price} to {name}";
  static const String enjoyLiveRoom =
      "Enjoy the wonderful journey of ${StringManager.appName} Chat";
  static const String message = 'Message';
  static const subtitleFriend = "You haven’t added any friends. ";
  static const String me = "Me";
  static const String party = "Party";
  static const String classic = "9 Seats";
  static const String popular = "Popular";
  static const String youRemoveYourPassword = "you remove  your Password";
  static const String noAgen = "No Agency";
  static const String specialMessage = 'Special Message';
  static const String bannedForHours = "For {duration} hours";
  static const String bannedFromWriting = "You're banned from writing";
  static const String recommend_ = "🎉 Recommend";
  static const String adminPermissionsTitleWithName =
      'Admin permissions — "{name}"';
  static const String allPermissionsLabel = "All permissions";
  static const String permRemoveFromMic = 'Remove from mic/stage';
  static const String permMuteUsers = 'Mute users';
}
