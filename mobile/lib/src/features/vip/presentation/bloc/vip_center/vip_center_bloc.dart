import 'package:general/src/features/vip/vip_idempotency_key.dart';
import 'package:general/src/features/vip/vip_stamp.dart';
import 'package:general/src/features/vip/domain/entity/vip_center_entity.dart';
import 'package:general/src/features/vip/vip_parameters.dart';
import 'package:general/src/features/vip/vip_strings.dart';
import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/core/base/user_cache_invalidation.dart';
import 'package:general/src/features/vip/domain/use_case/get_vip_center_use_case.dart';
import 'package:general/src/features/vip/domain/use_case/use_vip.dart';
import 'package:general/src/features/vip/presentation/bloc/vip_center/vip_center_event.dart';
import 'package:general/src/features/vip/presentation/bloc/vip_center/vip_center_state.dart';

import '../../../data/models/vip_bag_item_model.dart';
import '../../../domain/entity/vip_bag_item_entity.dart';
import '../../../domain/use_case/get_vip_user_bag_uc.dart';
import '../../../domain/use_case/send_vip_uc.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

class VipCenterBloc extends Bloc<VipCenterEvents, VipStates> {
  final GetVipCenterUseCase fetchVipCenterUseCase;
  final UseVipUseCase useVipUseCase;
  final SendVipUc sendVips;
  final GetVipUserBagUc getVipMyBag;

  VipCenterBloc({
    required this.fetchVipCenterUseCase,
    required this.useVipUseCase,
    required this.sendVips,
    required this.getVipMyBag,
  }) : super(const VipStates()) {
    on<GetVipCenterEvent>(_getVipCenterEvent);
    on<UseAndUnuseVipEvent>(_useAndUnuseVipEvent);
    on<SendVipEvent>(_sendVipEvent);
    on<GetVipBagEvent>(_getVipMyBagEvent);
    on<LocalChangVipDataEvent>(_localChangeData);
  }

  Future<void> _getVipCenterEvent(
      GetVipCenterEvent event, Emitter<VipStates> emit) async {
    if (event.isLoading == true) {
      emit(state.copyWith(requestState: RequestState.loading));
    }
    final result = await fetchVipCenterUseCase();
    await result.fold<Future<void>>(
      (left) {
        emit(
          state.copyWith(
            requestState: handleErrorResponse(left),
            message: NetworkExceptions.getErrorMessage(left),
          ),
        );
        return Future<void>.value();
      },
      (right) {
        final List<VipCenterEntity> vipList =
            right.data!.where((privilege) => privilege.isBuy == true).toList();
        emit(
          state.copyWith(
              requestState:
                  handleLoadedResponse<List<VipCenterEntity>>(right.data),
              vip: right.data,
              boughtvip: vipList),
        );
        // OVip catalog = the server's "extras" pipeline (OVipObserver bumps
        // extra_updated_at). Stamp the client's extra time so the next
        // app-check compares against it (cache_update.extras).
        return vipStamp.save();
      },
    );
  }

  Future<void> _getVipMyBagEvent(
      GetVipBagEvent event, Emitter<VipStates> emit) async {
    emit(state.copyWith(requestStateVipBag: RequestState.loading));

    final result = await getVipMyBag();
    result.fold(
      (left) {
        emit(
          state.copyWith(
            requestStateVipBag: handleErrorResponse(left),
            vipBagMessage: NetworkExceptions.getErrorMessage(left),
          ),
        );
      },
      (right) {
        // final List<VipCenterEntity> vipList =
        //     right.data!.where((privilege) => privilege.isBuy == true).toList();
        emit(
          state.copyWith(
            requestStateVipBag:
                handleLoadedResponse<List<VipBagItemModel>>(right.data),
            vipBag: right.data,
          ),
        );
      },
    );
  }

  Future<void> _sendVipEvent(
      SendVipEvent event, Emitter<VipStates> emit) async {
    AppToast.show(event.context, VipStrings.done.tr(), tone: AppToastTone.success, loading: true);
    final result = await sendVips(BuyVipParameter(
      type: '0',
      toUserId: event.toUserId,
      vipId: event.targetId,
      idempotencyKey: event.idempotencyKey,
    ));
    result.fold(
      (left) {
        emit(
          state.copyWith(
            sendVipState: handleErrorResponse(left),
            sendVipMessage: NetworkExceptions.getErrorMessage(left),
          ),
        );
      },
      (right) {
        // final List<VipCenterEntity> vipList =
        //     right.data!.where((privilege) => privilege.isBuy == true).toList();
        emit(
          state.copyWith(
            sendVipState: RequestState.loaded,
            sendVipMessage: right,
          ),
        );

        AppToast.success(event.context, VipStrings.done.tr());
      },
    );
  }

  Future<void> _useAndUnuseVipEvent(
      UseAndUnuseVipEvent event, Emitter<VipStates> emit) async {
    emit(state.copyWith(reqStateUseUnuse: RequestState.loading));
    AppToast.show(event.context, '', tone: AppToastTone.success, loading: true);
    final result = await useVipUseCase(
      BuyVipParameter(
        type: event.type,
        vipId: event.targetId,
        // Never actually sent: useVip() attaches no Idempotency-Key header
        // (not a charge). Only present because the field is required.
        idempotencyKey: VipIdempotencyKey.generate(),
      ),
    );

    result.fold(
      (left) => emit(
        state.copyWith(
          reqStateUseUnuse: RequestState.error,
          message: NetworkExceptions.getErrorMessage(left),
        ),
      ),
      (right) {
        emit(
          state.copyWith(
            reqStateUseUnuse: RequestState.loaded,
            message: right,
          ),
        );
        add(
          LocalChangVipDataEvent(
            targetId: event.targetId,
            useType: event.type == '0' ? false : true,
          ),
        );
        UserCacheInvalidation.invalidate(MyDataModel.getInstance().id ?? -1);
        di<FetchUserDataBloc>().add(const FetchMyDataEvent(isLoading: false));
        // The VIP's items replace what was worn: the bag's cached marks are stale.
        unawaited(Places.call('bag.wear_changed', const <String, Object?>{}));
        AppToast.success(event.context, VipStrings.done.tr());
      },
    );
  }

  FutureOr<void> _localChangeData(
      LocalChangVipDataEvent event, Emitter<VipStates> emit) async {
    final List<VipBagItemEntity> result =
        List<VipBagItemEntity>.from(state.vipBag);

    if (event.useType == true) {
      for (int index = 0; index < result.length; index++) {
        if (event.targetId == result[index].targetId.toString()) {
          result[index] = result[index].copyWith(isUsed: true, using: true);
        } else {
          result[index] = result[index].copyWith(isUsed: false);
        }
      }
    } else {
      final index = result.indexWhere(
        (element) => element.targetId.toString() == event.targetId,
      );
      // كان ناقص: indexWhere بترجّع -1 لو الحقيبة اتحدّثت (GetVipBagEvent من
      // شراء VIP) أثناء انتظار رد /vips/use، و result[-1] كان بيرمي RangeError
      // ويقفل الشاشة بعد عملية إلغاء استخدام ناجحة على السيرفر.
      if (index < 0) return;
      result[index] = result[index].copyWith(isUsed: false);
    }
    emit(state.copyWith(vipBag: result));
  }
}
