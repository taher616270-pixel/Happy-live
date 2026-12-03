import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/places.dart';

/// Opens the conversation with the OWNER of a shipping agency, through the chat feature's `chats.open` place. [ownerId] is the owner's
/// `users.id` (never the agency's id, never the shown uid). The viewer being that owner changes nothing: it opens like any other. With no
/// chat installed, or no owner yet (id 0), nothing happens.
Future<void> openAgencyOwnerChat(
  BuildContext context, {
  required int? ownerId,
  String? name,
  String? image,
}) async {
  if (ownerId == null || ownerId <= 0) return;
  final open = Places.entry('chats.open', 'chats')
      ?.get<Future<void> Function(BuildContext, Map<String, Object?>)>('openConversation');
  if (open == null) return;
  await open(context, <String, Object?>{
    'name': name ?? '',
    'image': image ?? '',
    'userId': '$ownerId',
    'hasColorName': false,
    'extras': const {'stranger_cap_exempt': true},
  });
}
