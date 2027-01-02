import 'package:general/src/features/invitation/domain/entities/earn_invite_entity.dart';
import 'package:general/src/features/invitation/invitation_number.dart';

class EarnInviteModel extends EarnInviteEntity {
  const EarnInviteModel({
    required super.totalEarned,
    required super.dayEarned,
    required super.totalInvited,
    required super.dayInvited,
    super.commissionPercent,
    super.claimableIncome,
    super.withdrawalLimit,
  });

  /// Maps the unified `GET /invitations/summary` response (see
  /// UserService::getInvitationSummary) onto the entity. The backend keys are
  /// the source of truth; figures arrive as numbers (possibly with decimals),
  /// so parsing tolerates both `5` and `5.0`. The coin figures are whole coins
  /// (the server books them rounded down); the commission rate is not, and is
  /// read as it is.
  factory EarnInviteModel.fromMap(Map<String, dynamic> map) {
    int parseValue(dynamic value, [int fallback = 0]) {
      if (value == null) return fallback;
      if (value is num) return value.round();
      return num.tryParse(value.toString())?.round() ?? fallback;
    }

    return EarnInviteModel(
      totalEarned: parseValue(map['total_earned']),
      dayEarned: parseValue(map['day_earned']),
      totalInvited: parseValue(map['total_invited']),
      dayInvited: parseValue(map['day_invited']),
      commissionPercent: InvitationNumber.read(map['commission_percent']),
      claimableIncome: parseValue(map['extractable_now']),
      withdrawalLimit: parseValue(map['withdrawal_limit'], 50000),
    );
  }
}
