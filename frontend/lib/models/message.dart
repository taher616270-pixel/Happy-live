class Message {
  const Message({
    required this.id,
    required this.type,
    required this.senderId,
    required this.senderName,
    required this.senderAvatar,
    required this.text,
    this.imageUrl,
    this.kind,
    this.value,
    required this.createdAt,
  });

  final String id;
  final String type;
  final String senderId;
  final String senderName;
  final String senderAvatar;
  final String text;
  final String? imageUrl;
  final String? kind;
  final String? value;
  final DateTime createdAt;

  factory Message.fromJson(Map<String, dynamic> json) => Message(
        id: (json['id'] ?? '').toString(),
        type: (json['type'] ?? 'text').toString(),
        senderId: (json['senderId'] ?? '').toString(),
        senderName: (json['senderName'] ?? '').toString(),
        senderAvatar: (json['senderAvatar'] ?? '').toString(),
        text: (json['text'] ?? '').toString(),
        imageUrl: (json['imageUrl'] ?? json['image_url'])?.toString(),
        kind: json['kind']?.toString(),
        value: json['value']?.toString(),
        createdAt: DateTime.tryParse((json['createdAt'] ?? '').toString()) ?? DateTime.fromMillisecondsSinceEpoch(0),
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'type': type,
        'senderId': senderId,
        'senderName': senderName,
        'senderAvatar': senderAvatar,
        'text': text,
        if (imageUrl != null) 'imageUrl': imageUrl,
        if (kind != null) 'kind': kind,
        if (value != null) 'value': value,
        'createdAt': createdAt.toIso8601String(),
      };
}
