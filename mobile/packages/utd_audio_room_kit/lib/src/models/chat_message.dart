class UTDChatMessage {
  /// The sender's id AS THE SENDER WROTE IT in the message. Peer-supplied, so it is never trusted for a
  /// decision (who is banned, who is a host); it is the app's own user id and may differ from the identity
  /// the room knows him by (`user_123` vs `123`). Kept exactly as sent.
  final String senderUserId;

  /// Who the TRANSPORT says sent it: the identity the room authenticated for the publishing participant,
  /// which the sender cannot choose. Null for a message the kit did not receive from a participant (one
  /// the app added itself, or an engine-injected frame). Not part of the wire payload, so a sender cannot
  /// supply it, and [fromJson] never reads it. Use it, not [senderUserId], to decide anything about the sender.
  final String? senderIdentity;
  final String senderName;
  final String text;
  final DateTime timestamp;
  final Map<String, dynamic> userData;
  final String messageID;

  UTDChatMessage({
    required this.senderUserId,
    this.senderIdentity,
    required this.senderName,
    required this.text,
    required this.timestamp,
    this.userData = const {},
    String? messageID,
  }) : messageID =
            messageID ?? DateTime.now().millisecondsSinceEpoch.toString();

  Map<String, String> get attributes =>
      userData.map((k, v) => MapEntry(k, v.toString()));

  Map<String, dynamic> toJson() => {
        'message': 'chatMessage',
        'senderUserId': senderUserId,
        'senderName': senderName,
        'text': text,
        'timestamp': timestamp.millisecondsSinceEpoch,
        'messageID': messageID,
        if (userData.isNotEmpty) 'userData': userData,
      };

  factory UTDChatMessage.fromJson(Map<String, dynamic> json) {
    return UTDChatMessage(
      senderUserId: json['senderUserId'] as String? ?? '',
      senderName: json['senderName'] as String? ?? '',
      text: json['text'] as String? ?? '',
      timestamp: DateTime.fromMillisecondsSinceEpoch(
        json['timestamp'] as int? ?? 0,
      ),
      userData: (json['userData'] as Map<String, dynamic>?) ?? {},
      messageID: json['messageID'] as String?,
    );
  }

  /// The same message, with the identity the transport authenticated attached.
  UTDChatMessage withSenderIdentity(String? identity) => UTDChatMessage(
        senderUserId: senderUserId,
        senderIdentity: identity,
        senderName: senderName,
        text: text,
        timestamp: timestamp,
        userData: userData,
        messageID: messageID,
      );

  /// The same message under [name]. The kit sets it from the transport's identity of the sender; the name the sender wrote is
  /// what [senderName] holds until then.
  UTDChatMessage withSenderName(String name) => UTDChatMessage(
        senderUserId: senderUserId,
        senderIdentity: senderIdentity,
        senderName: name,
        text: text,
        timestamp: timestamp,
        userData: userData,
        messageID: messageID,
      );

  static bool isChat(Map<String, dynamic> json) =>
      json['message'] == 'chatMessage';
}
