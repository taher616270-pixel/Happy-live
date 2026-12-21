import 'package:flutter/widgets.dart' show Locale;

/// User-facing strings for the package's built-in default UI.
///
/// All labels are defaulted via the [UTDRoomStrings.en] / [UTDRoomStrings.ar]
/// factories, so a consumer never has to supply strings to get a working room.
/// Pass a custom instance (or one of the factories) to `UTDAudioRoomConfig.strings`
/// to translate/relabel without replacing whole widgets.
///
/// A few entries are templates that take an argument — these are functions
/// (e.g. [seatNumber], [invitedToSeat], [roleChangedTo]).
String _defaultMembersCount(int n) => '$n in the room';

class UTDRoomStrings {
  // Seat actions
  final String takeSeat;
  final String switchSeat;
  final String leaveSeat;
  final String stepDown;
  final String lockSeat;
  final String unlockSeat;
  final String muteUser;
  final String unmuteUser;
  final String kickFromSeat;
  final String inviteToSpeak;

  // Audience / speaker requests
  final String applyToSpeak;
  final String cancelRequest;
  final String requestSent;

  // Host panels
  final String memberList;
  final String requestQueue;
  final String approve;
  final String reject;
  final String promote;
  final String demote;
  final String ban;
  final String unban;
  final String banManagement;

  // Generic
  final String cancel;
  final String confirm;
  final String retry;
  final String exit;
  final String close;

  // Feedback / states
  final String seatLocked;
  final String seatReserved;
  final String actionFailed;

  /// Shown when accepting a speaker invitation that has already expired,
  /// been declined elsewhere, or been superseded by a newer one.
  final String invitationExpired;

  /// Shown when the invited seat was taken/locked before the accept landed.
  final String invitationSeatTaken;
  final String noPendingRequests;
  final String noOtherMembers;
  final String noBans;
  final String emptyChatHint;
  final String connectionFailed;
  final String connectionLost;

  /// Shown on the connect-error view when the engine refuses because audio rooms
  /// are not activated for the project (a non-ban 403 / forbidden), as opposed to
  /// a transient network failure.
  final String serviceNotAvailable;

  /// Shown on the connect-error view when the engine refuses because the
  /// CUSTOMER'S project or account is suspended (`project_suspended` /
  /// `client_suspended`).
  ///
  /// Deliberately says nothing about billing, and nothing that reads like a
  /// block on this person. The engine's own message on that refusal is written
  /// for the developer ("settle the invoice and service resumes immediately")
  /// and must never reach an end user — showing an account problem as a
  /// personal ban is exactly the mistake the old `contains('ban')` match made.
  final String serviceSuspended;

  // Confirm dialogs
  final String leaveSeatTitle;
  final String leaveSeatBody;
  final String stepDownTitle;
  final String stepDownBody;

  // Templates
  final String Function(int seatNumber) seatNumber;
  final String Function(String name, int seatNumber) invitedToSeat;
  final String Function(String role) roleChangedTo;

  // Comment lock
  /// Shown in place of the composer when chat is locked and the local user
  /// (guest/audience/visitor) may not comment.
  final String commentsLocked;

  /// Host/admin control label/tooltip to lock comments.
  final String lockComments;

  /// Host/admin control label/tooltip to unlock comments.
  final String unlockComments;

  /// Room-chat system line posted when the host locks comments.
  final String commentsLockedAnnouncement;

  /// Room-chat system line posted when the host unlocks comments.
  final String commentsUnlockedAnnouncement;

  /// Shown when a seat take / move could not start because the room is still
  /// connecting (`UTDSeatErrorCode.connecting`).
  final String seatConnecting;

  /// Shown the moment a seat take / move starts waiting for the connection.
  final String seatConnectingWait;


  // 4.1.0: the default room page (header, controls bar, "More" sheet, seats).

  /// Hint of the chat capsule in the controls bar and of the message field.
  final String messageHint;

  /// The three things a host can do to one person: mute the comments (he stays in the room), remove him (he can come back), ban him.
  /// Added in 4.5.0 with defaults, so a hand-built `UTDRoomStrings(...)` keeps compiling.
  final String muteChat;
  final String unmuteChat;

  /// Shown to the member whose comments were muted, in the chat capsule and when he taps it.
  final String chatMutedNotice;
  final String kickFromRoom;
  final String chatLabel;
  final String mutedByHostLabel;
  final String mutedByHostMessage;
  final String canSpeakNowMessage;

  /// The label of the send button of the message composer.
  final String sendLabel;

  /// Under the host seat while it is empty.
  final String hostSeatLabel;

  /// What a screen reader says for the role mark beside a name, and for the mute badge on an avatar (the mark is an icon: the role must not be
  /// told by the icon and the color only).
  final String roleHostLabel;
  final String roleAdminLabel;
  final String micMutedLabel;

  /// The button that puts a user who is not on a seat onto a free one.
  final String takeMic;

  /// Control labels under the round buttons of the controls bar.
  final String micLabel;
  final String mutedLabel;
  final String speakerLabel;
  final String requestsLabel;
  final String moreLabel;

  /// Items of the "More" sheet.
  final String musicModeLabel;
  final String musicTitle;
  final String musicPickHint;
  final String pickMusicFile;
  final String changeMusicFile;
  final String musicLocalVolume;
  final String musicRoomVolume;
  final String musicSendToAll;
  final String musicSendToAllHint;
  final String musicPlayLabel;
  final String musicPauseLabel;
  final String musicStopLabel;
  final String musicErrorFormat;
  final String musicErrorOpen;
  final String musicErrorDecoder;
  final String musicErrorUnavailable;
  final String musicModeOffLabel;
  final String bannedMembersLabel;

  /// The room header and its exit sheet.
  final String leaveRoomTitle;
  final String minimizeRoom;
  final String exitRoom;
  final String roomIdLabel;

  /// Accessibility label of the member-count capsule: "{n} in the room".
  final String Function(int n) membersCount;

  const UTDRoomStrings({
    required this.takeSeat,
    required this.switchSeat,
    required this.leaveSeat,
    required this.stepDown,
    required this.lockSeat,
    required this.unlockSeat,
    required this.muteUser,
    required this.unmuteUser,
    required this.kickFromSeat,
    required this.inviteToSpeak,
    required this.applyToSpeak,
    required this.cancelRequest,
    required this.requestSent,
    required this.memberList,
    required this.requestQueue,
    required this.approve,
    required this.reject,
    required this.promote,
    required this.demote,
    required this.ban,
    required this.unban,
    required this.banManagement,
    required this.cancel,
    required this.confirm,
    required this.retry,
    required this.exit,
    required this.close,
    required this.seatLocked,
    required this.seatReserved,
    required this.actionFailed,
    required this.invitationExpired,
    required this.invitationSeatTaken,
    required this.noPendingRequests,
    required this.noOtherMembers,
    required this.noBans,
    required this.emptyChatHint,
    required this.connectionFailed,
    required this.connectionLost,
    required this.leaveSeatTitle,
    required this.leaveSeatBody,
    required this.stepDownTitle,
    required this.stepDownBody,
    required this.seatNumber,
    required this.invitedToSeat,
    required this.roleChangedTo,
    // Optional (English defaults) so existing callers constructing
    // [UTDRoomStrings] directly don't break when these are added.
    this.messageHint = 'Message…',
    this.muteChat = 'Mute comments',
    this.unmuteChat = 'Allow comments',
    this.chatMutedNotice = 'The host muted your comments in this room',
    this.kickFromRoom = 'Remove from the room',
    this.chatLabel = 'Chat',
    this.mutedByHostLabel = 'Muted by host',
    this.mutedByHostMessage = 'The host muted your microphone',
    this.canSpeakNowMessage = 'You can speak now',
    this.sendLabel = 'Send',
    this.hostSeatLabel = 'Host',
    this.roleHostLabel = 'Room owner',
    this.roleAdminLabel = 'Admin',
    this.micMutedLabel = 'Microphone muted',
    this.takeMic = 'Take the mic',
    this.micLabel = 'Mic',
    this.mutedLabel = 'Muted',
    this.speakerLabel = 'Speaker',
    this.requestsLabel = 'Requests',
    this.moreLabel = 'More',
    this.musicModeLabel = 'Singing mode',
    this.musicTitle = 'Music',
    this.musicPickHint = 'Pick a song from your phone',
    this.pickMusicFile = 'Choose a file',
    this.changeMusicFile = 'Change',
    this.musicLocalVolume = 'On my phone',
    this.musicRoomVolume = 'In the room',
    this.musicSendToAll = 'Send it to everyone',
    this.musicSendToAllHint = 'People in the room will hear it',
    this.musicPlayLabel = 'Play',
    this.musicPauseLabel = 'Pause',
    this.musicStopLabel = 'Stop',
    this.musicErrorFormat = 'This file format is not supported.',
    this.musicErrorOpen = 'The file could not be opened.',
    this.musicErrorDecoder = 'The song could not be played.',
    this.musicErrorUnavailable = 'The music player is not available.',
    this.musicModeOffLabel = 'Voice mode',
    this.bannedMembersLabel = 'Banned',
    this.leaveRoomTitle = 'Leave the room?',
    this.minimizeRoom = 'Minimize the room',
    this.exitRoom = 'Leave the room',
    this.roomIdLabel = 'ID',
    this.membersCount = _defaultMembersCount,
    this.commentsLocked = 'Comments are locked by the host',
    this.lockComments = 'Lock comments',
    this.unlockComments = 'Unlock comments',
    this.commentsLockedAnnouncement = '🔒 Comments locked by the host',
    this.commentsUnlockedAnnouncement = '🔓 Comments unlocked',
    this.seatConnecting = 'Connecting… please try again',
    this.seatConnectingWait = 'Connecting…',
    this.serviceNotAvailable = 'Audio rooms are not available for this app',
    this.serviceSuspended =
        'This room is temporarily unavailable. Please try again later.',
  });

  /// English defaults.
  factory UTDRoomStrings.en() => UTDRoomStrings(
        takeSeat: 'Take seat',
        switchSeat: 'Switch to this seat',
        leaveSeat: 'Leave seat',
        stepDown: 'Step down',
        lockSeat: 'Lock seat',
        unlockSeat: 'Unlock seat',
        muteUser: 'Mute',
        unmuteUser: 'Unmute',
        kickFromSeat: 'Remove from seat',
        inviteToSpeak: 'Invite to speak',
        applyToSpeak: 'Apply to speak',
        cancelRequest: 'Cancel request',
        requestSent: 'Request sent',
        memberList: 'Members',
        requestQueue: 'Speak requests',
        approve: 'Approve',
        reject: 'Reject',
        promote: 'Make admin',
        demote: 'Remove admin',
        ban: 'Ban',
        unban: 'Unban',
        banManagement: 'Banned users',
        cancel: 'Cancel',
        confirm: 'Confirm',
        retry: 'Retry',
        exit: 'Exit',
        close: 'Close',
        seatLocked: 'This seat is locked',
        seatReserved: 'This seat is reserved',
        actionFailed: 'Action failed. Please try again.',
        invitationExpired: 'This invitation is no longer valid.',
        invitationSeatTaken: 'That seat is no longer available.',
        noPendingRequests: 'No pending requests',
        noOtherMembers: 'No other members yet',
        noBans: 'No banned users',
        emptyChatHint: 'Say hello 👋',
        connectionFailed: 'Could not join the room',
        connectionLost: 'Connection lost',
        leaveSeatTitle: 'Leave seat?',
        leaveSeatBody: 'You will leave your seat and stop speaking.',
        stepDownTitle: 'Step down?',
        stepDownBody: 'You will leave the host seat.',
        seatNumber: (n) => 'Seat ${n + 1}',
        invitedToSeat: (name, n) =>
            '$name invited you to sit on seat #${n + 1}',
        roleChangedTo: (role) => 'Your role changed to $role',
        commentsLocked: 'Comments are locked by the host',
        lockComments: 'Lock comments',
        unlockComments: 'Unlock comments',
        commentsLockedAnnouncement: '🔒 Comments locked by the host',
        commentsUnlockedAnnouncement: '🔓 Comments unlocked',
      );

  /// Arabic defaults.
  factory UTDRoomStrings.ar() => UTDRoomStrings(
        messageHint: 'اكتب رسالة…',
        muteChat: 'كتم التعليقات',
        unmuteChat: 'السماح بالتعليقات',
        chatMutedNotice: 'اتكتمت تعليقاتك في الغرفة دي',
        kickFromRoom: 'طرد من الغرفة',
        chatLabel: 'شات',
        mutedByHostLabel: 'كتمك المضيف',
        mutedByHostMessage: 'المضيف كتم المايك بتاعك',
        canSpeakNowMessage: 'تقدر تتكلم دلوقتي',
        sendLabel: 'إرسال',
        hostSeatLabel: 'المضيف',
        roleHostLabel: 'صاحب الغرفة',
        roleAdminLabel: 'مشرف',
        micMutedLabel: 'المايك مكتوم',
        takeMic: 'اطلع على المايك',
        micLabel: 'المايك',
        mutedLabel: 'مكتوم',
        speakerLabel: 'السماعة',
        requestsLabel: 'الطلبات',
        moreLabel: 'المزيد',
        musicModeLabel: 'وضع الغناء',
        musicTitle: 'الموسيقى',
        musicPickHint: 'اختار أغنية من موبايلك',
        pickMusicFile: 'اختيار ملف',
        changeMusicFile: 'تغيير',
        musicLocalVolume: 'صوتها عندي',
        musicRoomVolume: 'صوتها للكل',
        musicSendToAll: 'ابعتها للكل',
        musicSendToAllHint: 'الموجودين في الغرفة هيسمعوها',
        musicPlayLabel: 'تشغيل',
        musicPauseLabel: 'إيقاف مؤقت',
        musicStopLabel: 'إيقاف',
        musicErrorFormat: 'صيغة الملف مش مدعومة.',
        musicErrorOpen: 'مقدرناش نفتح الملف.',
        musicErrorDecoder: 'مقدرناش نشغّل الأغنية.',
        musicErrorUnavailable: 'مشغّل الموسيقى مش متاح.',
        musicModeOffLabel: 'وضع الصوت',
        bannedMembersLabel: 'المحظورون',
        leaveRoomTitle: 'الخروج من الغرفة؟',
        minimizeRoom: 'تصغير الغرفة',
        exitRoom: 'خروج من الغرفة',
        roomIdLabel: 'ID',
        membersCount: (n) => '$n في الغرفة',
        takeSeat: 'الجلوس على الكرسي',
        switchSeat: 'الانتقال إلى هذا الكرسي',
        leaveSeat: 'مغادرة الكرسي',
        stepDown: 'النزول من الكرسي',
        lockSeat: 'قفل الكرسي',
        unlockSeat: 'فتح الكرسي',
        muteUser: 'كتم',
        unmuteUser: 'إلغاء الكتم',
        kickFromSeat: 'إزالة من الكرسي',
        inviteToSpeak: 'دعوة للتحدث',
        applyToSpeak: 'طلب التحدث',
        cancelRequest: 'إلغاء الطلب',
        requestSent: 'تم إرسال الطلب',
        memberList: 'الأعضاء',
        requestQueue: 'طلبات التحدث',
        approve: 'قبول',
        reject: 'رفض',
        promote: 'تعيين مشرف',
        demote: 'إزالة الإشراف',
        ban: 'حظر',
        unban: 'إلغاء الحظر',
        banManagement: 'المحظورون',
        cancel: 'إلغاء',
        confirm: 'تأكيد',
        retry: 'إعادة المحاولة',
        exit: 'خروج',
        close: 'إغلاق',
        seatLocked: 'هذا الكرسي مقفل',
        seatReserved: 'هذا الكرسي محجوز',
        actionFailed: 'فشل الإجراء. حاول مرة أخرى.',
        seatConnecting: 'جارٍ الاتصال… حاول مرة أخرى',
        seatConnectingWait: 'جارٍ الاتصال…',
        invitationExpired: 'انتهت صلاحية هذه الدعوة.',
        invitationSeatTaken: 'هذا الكرسي لم يعد متاحًا.',
        noPendingRequests: 'لا توجد طلبات معلّقة',
        noOtherMembers: 'لا يوجد أعضاء آخرون بعد',
        noBans: 'لا يوجد مستخدمون محظورون',
        emptyChatHint: 'ابدأ المحادثة 👋',
        connectionFailed: 'تعذّر الانضمام إلى الغرفة',
        connectionLost: 'انقطع الاتصال',
        serviceNotAvailable: 'غرف الصوت غير مفعّلة لهذا التطبيق',
        serviceSuspended: 'الغرفة غير متاحة حاليًا. حاول مرة أخرى لاحقًا.',
        leaveSeatTitle: 'مغادرة الكرسي؟',
        leaveSeatBody: 'سوف تغادر الكرسي وتتوقف عن التحدث.',
        stepDownTitle: 'النزول من الكرسي؟',
        stepDownBody: 'سوف تغادر كرسي المضيف.',
        seatNumber: (n) => 'الكرسي ${n + 1}',
        invitedToSeat: (name, n) => 'دعاك $name للجلوس على الكرسي رقم ${n + 1}',
        roleChangedTo: (role) {
          const labels = {
            'host': 'مضيف',
            'admin': 'مشرف',
            'guest': 'متحدث',
            'audience': 'مستمع',
          };
          return 'تم تغيير دورك إلى ${labels[role] ?? role}';
        },
        commentsLocked: 'التعليقات مقفلة من قبل المضيف',
        lockComments: 'قفل التعليقات',
        unlockComments: 'فتح التعليقات',
        commentsLockedAnnouncement: '🔒 تم قفل التعليقات من قبل المضيف',
        commentsUnlockedAnnouncement: '🔓 تم فتح التعليقات',
      );

  /// The default strings for [locale]: Arabic for `ar`, English otherwise.
  factory UTDRoomStrings.forLocale(Locale locale) => locale.languageCode == 'ar' ? UTDRoomStrings.ar() : UTDRoomStrings.en();
}
