import 'package:general/src/core/index.dart';

class ChatStrings {
  ChatStrings._();

  static String get unreadTab => ChatStrings.chatUnread.tr();
  static String get newChat => ChatStrings.chatNewChat.tr();

  static String get contactsPermissionDenied =>
      ChatStrings.chatContactsPermissionDenied.tr();
  static String get contactsOnApp => ChatStrings.chatContactsOnApp.tr();
  static String get inviteFriendsToApp =>
      ChatStrings.chatInviteFriendsToApp.tr();
  static String get invite => ChatStrings.inviteKey.tr();

  static String get loadingContacts => ChatStrings.chatLoadingContacts.tr();
  static String get peopleOnApp => ChatStrings.chatPeopleOnApp.tr();
  static String get friendsOnApp => ChatStrings.chatFriendsOnApp.tr();
  static String get noFriendsYet => ChatStrings.chatNoFriendsYet.tr();
  static String get friendsFetchError =>
      ChatStrings.chatFriendsFetchError.tr();
  static String get inviteFromContacts =>
      ChatStrings.chatInviteFromContacts.tr();

  static String get startNewChat => ChatStrings.chatStartNewChat.tr();
  static String get noSearchResults => ChatStrings.chatNoResults.tr();
  static String get searchFailed => ChatStrings.chatSearchFailed.tr();
  static String get searchInContacts => ChatStrings.chatSearchInContacts.tr();

  static String get tryAgain => ChatStrings.chatTryAgain.tr();
  static String get contactsFetchError =>
      ChatStrings.chatContactsFetchError.tr();
  static String get contactsTimeout => ChatStrings.chatContactsTimeout.tr();
  static String get contactsOffline => ChatStrings.chatContactsOffline.tr();
  static String get contactsServerError => ChatStrings.chatContactsServerError.tr();
  static String get noContactsMatch => ChatStrings.chatNoContactsMatch.tr();
  static String get messageAction => ChatStrings.chat.tr();


  static const String youHaveReachedLimitMessages =
      "You have reached the limit for sending messages";
  static const String deletedThisMessage = "You deleted this message";
  static const String messageWasDeleted = "This message was deleted";
  static const String messages = "Messages";
  static const String noMessages = "No available messages !!";
  static const String noMessagesMsg =
      "We couldn't find any messages. Please try again later.";
  static const String MicPermission = "Can not use Microphone!";
  static const String MicPermissionDescription =
      "Please enable microphone access in the system settings!";
  static const String openSettings = "Open settings";
  static const String mediaOpenFailed = "Could not open this file.";
  static const String cropPhoto = "Crop";
  static const String trimFailed = "Could not prepare the video. Please try again.";
  static const String addCaption = "Add a caption...";
  static const String micEnabledHoldAgain = "Microphone is on. Hold the mic button to record.";
  static const String voiceStartFailed = "Could not start recording. Please try again.";
  static const String voiceHoldToRecord = "Hold the mic button to record, release to send";
  static const String composerAttach = "Attach";
  static const String composerCamera = "Camera";
  static const String composerSend = "Send";
  static const String composerMic = "Voice message";
  static const String voiceSlideToCancel = "Slide to cancel";
  static const String you = "You";
  static const String deleteChatTitle =
      "Confirm deletion of this conversation?";
  static const String deleteChatSubTitle =
      "This action cannot be undone, and all messages in this chat will be permanently deleted.";
  static const String file = "file";
  static const String resendMessage = 'Resend Message';
  static const String deleteMessage = "Delete message?";
  static const String removeForAll = "Delete for everyone";
  static const String removeForMe = "Delete for me";
  static const String copied = "copied";
  static const String unsupportedMessage = "Unsupported message";
  static const String typeMessage = "Type a message";
  static const noGroupsYet = "No groups yet";
  static const String mediaSettings = "Media Settings";
  static const String autoDownloadPhotos = "Auto-download photos";
  static const String autoDownloadVideos = "Auto-download videos";
  static const String autoDownloadPhotosOn = "Photos download by themselves";
  static const String autoDownloadVideosOn = "Videos download by themselves";
  static const String voiceAlwaysAuto = "Voice messages always download by themselves";
  static const String downloadMedia = "Download";
  static const String cancelDownload = "Cancel download";
  static const String retryDownload = "Retry download";
  static const String alwaysAutoSave = "Always";
  static const String wifiAndCellular = "Wi-Fi + Cellular";
  static const String wifiOnly = "Wi-Fi only";
  static const String savesCellularData = "Saves cellular data";
  static const String cellularOnly = "Cellular only";
  static const String usefulIfWifiLimited = "Useful if Wi-Fi is limited";
  static const String viewGroupInfo = "View group info";
  static const String blockUserBtn = "Block user";
  static const String userNameLabel = "user name";
  static const String messageFromUserLabel = "message from user";
  static const String chatUnread = 'Unread';
  static const String chatNewChat = 'New chat';
  static const String chatContactsPermissionDenied = 'Contacts permission denied — tap to retry';
  static const String chatContactsOnApp = 'Your contacts on the app';
  static const String chatInviteFriendsToApp = 'Invite your friends to the app';
  static const String chatLoadingContacts = 'Loading your contacts...';
  static const String chatPeopleOnApp = 'People on the app';
  static const String chatFriendsOnApp = 'Your friends on the app';
  static const String chatNoFriendsYet = 'You have no friends yet';
  static const String chatFriendsFetchError = 'Failed to load friends list';
  static const String chatInviteFromContacts = 'Invite from contacts';
  static const String chatStartNewChat = 'Start a new chat';
  static const String chatNoResults = 'No results';
  static const String chatSearchFailed = 'The search could not finish. Check your connection and try again';
  static const String chatSearchInContacts = 'Search in contacts';
  static const String chatTryAgain = 'Try again';
  static const String chatContactsFetchError = 'Failed to load contacts';
  static const String chatContactsTimeout = 'Loading your contacts took too long. Check your connection and try again';
  static const String chatContactsOffline = 'No internet connection. Check it and try again';
  static const String chatContactsServerError = 'The server could not check your contacts right now. Try again in a moment';
  static const String chatNoContactsMatch = 'No results match your search';
  static const String viewProfile = 'View profile';
  static const String reportUser = 'Report user';
  static const String reportTitle = 'Report';
  static const String reportExplain = 'The last 5 messages of this conversation will be sent to us. This person will not know that you reported or blocked them.';
  static const String reportAlsoBlock = 'Block {name}';
  static const String reportAlsoBlockHint = 'This person will not be able to message or call you.';
  static const String reportSent = 'Report sent';
  static const String reportSentAndBlocked = 'Report sent and the person is blocked';
  static const String reportAlreadyDone = 'You already reported this person';
  static const String reportFailed = 'The report could not be sent';
  static const String reportSentBlockFailed = 'The report was sent, but blocking the person failed';
  static const String deleteChatAction = 'Delete chat';
  static const String pinChat = 'Pin chat';
  static const String cancelSelection = 'Cancel selection';
  static const String unpinChat = 'Unpin chat';
  static const String viewContact = 'View contact';
  static const String clearChatContent = 'Clear chat content';
  static const String clearChatContentDesc = 'The messages of this chat are removed for you only. The other person keeps them. Continue?';
  static const String autoDownloadSection = 'Auto-download';
  static const String mediaAutoDownloadOff = 'You must tap media to download it (saves more data)';
  static const String whenToAutoDownload = 'When to auto-download';
  static const String conversations = 'Conversations';
  static const String inviteGreeting = 'Hi {name}! ';
  static const String inviteShareBody = 'Join me on {app}! Download the app here: {link}';

  static const String unableToShare = "Unable to share the invitation.";
  static const String chat = "Chat";
  static const String chatUnavailable = "Chat is unavailable right now";
  static const String chatUnavailableHint = "We are working on it. Please try again later.";
  static const String inviteKey = "Invite";
  static const String friendRequest = 'Friend request';
  static const String friendRequestSent = 'Request sent';
  static const String cancelFriendRequest = 'Cancel';
  static const String acceptFriendRequest = 'Accept';
  static const String declineFriendRequest = 'Decline';
  static const String noChats = "It looks like there are no chats here!";
  static const String done = "Done";
  static const String groups = 'Groups';
  static const String channels = 'Channels';
  static const String officialTeam = 'Official team';
  static const String recentChats = "Recent chats";
  static const String maxFiveChats = "You can select up to 5 chats";
  static const String sendToMyChats = "Send to my chats";
  static const String largeVideo = 'your video is so big to be uploaded';
  static const String internetConnection =
      'No internet connection. Please check your network settings';
  static const String message = 'Message';
  static const String video = 'Video';
  static const String voice = "Voice";
  static const String playVoice = 'Play';
  static const String pauseVoice = 'Pause';
  static const String noAlerts = "No alerts available !!";
  static const String emptyNotifications =
      "You're all caught up, no new notifications for now";
  static const String noOlderMessages = "No older messages";
  static const String downloadingChats = "Downloading your chats…";
  static const String waitingForConnection = "Waiting for connection…";
  static const String messageNotSent = "Message not sent";
  static const String deleteLabel = "Delete";
  static const String weekdaySaturday = 'Saturday';
  static const String weekdaySunday = 'Sunday';
  static const String weekdayMonday = 'Monday';
  static const String weekdayTuesday = 'Tuesday';
  static const String weekdayWednesday = 'Wednesday';
  static const String weekdayThursday = 'Thursday';
  static const String weekdayFriday = 'Friday';
  static const String monthJanuary = 'January';
  static const String monthFebruary = 'February';
  static const String monthMarch = 'March';
  static const String monthApril = 'April';
  static const String monthMay = 'May';
  static const String monthJune = 'June';
  static const String monthJuly = 'July';
  static const String monthAugust = 'August';
  static const String monthSeptember = 'September';
  static const String monthOctober = 'October';
  static const String monthNovember = 'November';
  static const String monthDecember = 'December';

  static const String timeNow = 'Now';
  static const String readMore = 'Read more';
  static const String attachFromGallery = 'Photo from gallery';
  static const String attachTakePhoto = 'Take a photo';
  static const String attachVideo = 'Video';
  static const String callAction = 'Call';
  static const String noUserWithId = 'No user has this ID';
  static const String whatsAppAction = 'WhatsApp';
  static const String copyAction = 'Copy';
  static const String replyAction = 'Reply';
  static const String forwardAction = 'Forward';
  static const String forwardTo = 'Forward to';
  static const String forwardedLabel = 'Forwarded';
  static const String editedLabel = 'Edited';
  static const String editAction = 'Edit';
  static const String editMessage = 'Edit message';
  static const String editMessageHint = 'Write the message';
  static const String saveChanges = 'Save Changes';
  static const String removeLinkPreview = 'Remove the link preview';
  static const String openLink = 'Open the link';
  static const String closeAction = 'Close';
  static const String pauseAction = 'Pause';
  static const String resumeAction = 'Resume';
  static const String messageNotFound = 'This message could not be found';
  static const String scrollToLatest = 'Scroll to the latest message';
  static const String unreadMessagesDivider = '{count} unread messages';
}
