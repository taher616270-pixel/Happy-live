class SendMessageAllPram {
  final String users;
  final String? type;
  final String? message;
  final String? url;
  final String? exceptUsers;

  const SendMessageAllPram(
      {required this.users,
      this.message,
      this.type,
      this.url,
      this.exceptUsers});
}
