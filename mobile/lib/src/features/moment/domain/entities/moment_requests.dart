import 'package:general/src/components/idempotency_key/idempotency_key.dart';
import 'dart:io';

import 'package:equatable/equatable.dart';

/// What the feed asks for. Moved verbatim out of `core/constants/enums.dart`.
enum MomentType { search, popular, myMoment }

/// The request parameters of the moments use cases. Moved verbatim out of `core/base/parameters.dart`.

class AddMomentParametersUC extends Equatable {
  final String? text;
  final List<File>? multiImages;

  const AddMomentParametersUC({
    this.text,
    this.multiImages,
  });

  @override
  List<Object?> get props => [
        text,
        multiImages,
      ];
}

class SendGiftMomentParameter extends Equatable {
  final String momentID;
  final String number;
  final String giftId;

  /// the 'bag' type when the gift is being spent out of the bag, null when it
  /// is being bought with coins.
  final String? giftType;

  /// a#91 (Maryam's 2nd review) — one key per tap, generated here. A moment
  /// gift can be sent repeatedly on purpose.
  final String idempotencyKey;

  SendGiftMomentParameter({
    required this.momentID,
    required this.number,
    required this.giftId,
    this.giftType,
    String? idempotencyKey,
  }) : idempotencyKey = idempotencyKey ?? IdempotencyKey.generate();

  @override
  List<Object?> get props => [momentID, number, giftId, giftType];
}

class MomentsParam extends Equatable {
  final String? userId;
  final String? type;
  final String? page;

  const MomentsParam({this.userId, this.type, this.page});

  @override
  List<Object?> get props => [userId, type, page];
}

class ReportMomentParam extends Equatable {
  final String description;
  final String momentId;
  final String type;

  const ReportMomentParam({
    required this.description,
    required this.momentId,
    required this.type,
  });

  @override
  List<Object?> get props => [description, momentId, type];
}

class GetMomentCommentPrameter extends Equatable {
  final String page;
  final String momentId;

  const GetMomentCommentPrameter({
    required this.page,
    required this.momentId,
  });

  @override
  List<Object?> get props => [page, momentId];
}

class GetMomentLikePrameter extends Equatable {
  final String page;
  final String momentId;

  const GetMomentLikePrameter({required this.page, required this.momentId});

  @override
  List<Object?> get props => [page, momentId];
}

class AddMomentCommentPrameter extends Equatable {
  final String comment;
  final String momentId;

  const AddMomentCommentPrameter({
    required this.comment,
    required this.momentId,
  });

  @override
  List<Object?> get props => [comment, momentId];
}

class DeleteMomentCommentPrameter extends Equatable {
  final String commentId;
  final String momentId;

  const DeleteMomentCommentPrameter({
    required this.commentId,
    required this.momentId,
  });

  @override
  List<Object?> get props => [commentId, momentId];
}
