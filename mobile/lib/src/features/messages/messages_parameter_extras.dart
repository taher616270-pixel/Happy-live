import 'package:general/src/features/chats/common/messages_parameter.dart';

extension MessagesParameterExtras on MessagesParameter {
  bool get isNotFriend => extras['not_friend'] == true;

  /// A feature that opens the conversation says the other person may be written to without the friendship rule (the server decides too).
  bool get strangerCapExempt => extras['stranger_cap_exempt'] == true;
}
