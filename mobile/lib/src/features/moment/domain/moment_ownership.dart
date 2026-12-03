import 'package:general/src/features/moment/domain/entities/moment_entity.dart';

/// Ownership is decided by the account's small id (`users.id`), never by the
/// display uid, which can be a special id and differs from it.
bool isMyMoment(MomentEntity moment, int? myUserId) =>
    myUserId != null && myUserId != 0 && moment.userId == myUserId;
