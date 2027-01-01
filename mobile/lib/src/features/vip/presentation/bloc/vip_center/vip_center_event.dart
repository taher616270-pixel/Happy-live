import 'package:general/src/features/vip/vip_idempotency_key.dart';
import 'package:equatable/equatable.dart';
import 'package:flutter/material.dart';

abstract class VipCenterEvents extends Equatable {
  const VipCenterEvents();
  @override
  List<Object?> get props => [];
}

class GetVipCenterEvent extends VipCenterEvents {
  final bool isLoading ;
  const GetVipCenterEvent({this.isLoading = true});

    @override
  List<Object?> get props => [isLoading];
}

class UseAndUnuseVipEvent extends VipCenterEvents {
  final String type;
  final String targetId;
  final BuildContext context;
  const UseAndUnuseVipEvent({
    required this.type,
    required this.targetId,
    required this.context,
  });
}

class GetVipBagEvent extends VipCenterEvents {
  const GetVipBagEvent();
}

class SendVipEvent extends VipCenterEvents {
  final String toUserId;
  final String targetId;
  final BuildContext context;

  /// a#91 (Maryam's 2nd review) — one key per tap, generated here.
  final String idempotencyKey;

  SendVipEvent({
    required this.toUserId,
    required this.targetId,
    required this.context,
    String? idempotencyKey,
  }) : idempotencyKey = idempotencyKey ?? VipIdempotencyKey.generate();
}

class LocalChangVipDataEvent extends VipCenterEvents {
  final String targetId;
  final bool useType;

  const LocalChangVipDataEvent({required this.targetId,
    required this.useType,
  });
}