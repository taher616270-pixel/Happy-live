import 'package:general/src/features/vip/vip_parameters.dart';
import 'package:bloc_concurrency/bloc_concurrency.dart';
import 'package:general/src/core/index.dart';
import 'dart:async';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/user_cache_invalidation.dart';
import 'package:general/src/features/vip/domain/use_case/buy_vip_use_case.dart';
import 'package:general/src/features/vip/presentation/bloc/vip_center/vip_center_bloc.dart';
import 'package:general/src/features/vip/presentation/bloc/vip_center/vip_center_event.dart';

import 'buy_vip_event.dart';
import 'buy_vip_state.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

class BuyVipBloc extends Bloc<BaseBuyVipEvent, BuyVipState> {
  final BuyVipUseCase buyVipUseCase;

  BuyVipBloc({required this.buyVipUseCase}) : super(const BuyVipState()) {
    on<BuyVipEvent>(
      // a#120 (Maryam's 3rd review): disabling the button is a UI-layer
      // convention, not a real lock — droppable() ignores any BuyVipEvent
      // dispatched while one is already being handled, so a race that
      // somehow gets two taps through (e.g. two separate widgets, or the
      // button rebuilding mid-tap) still can't fire two requests.
      transformer: droppable(),
      (event, emit) async {
        emit(state.copyWith(requestState: RequestState.loading));
        final result = await buyVipUseCase(BuyVipParameter(
          type: event.type,
          toUserId: event.toUserId ?? '',
          vipId: event.vipId,
          idempotencyKey: event.idempotencyKey,
        ));

        result.fold(
          (left) {
            emit(
              state.copyWith(
                requestState: RequestState.error,
                message: NetworkExceptions.getErrorMessage(left),
              ),
            );
            Places.call('wallet.spend_failure', {'context': event.context, 'price': event.price, 'message': state.message});
          },
          (right) {
            emit(
              state.copyWith(
                requestState: RequestState.loaded,
                message: right,
              ),
            );

            AppToast.success(event.context, StringManager.success.tr());
                
            // كان ناقص: التلات نداءات دي كانت موجودة، وضاعت في كوميت 069e9102e
            // ("add new scenario in vip") وهو بينقل تحديث الحقيبة من MyBagBloc
            // لـVipCenterBloc — اتشال FetchMyDataEvent بالكامل واتعلّم على
            // GetVipCenterEvent بلا أي سبب مكتوب. النتيجة إن الشراء الناجح
            // مابيحدّثش لا الكتالوج (فيفضل يقول is_bought=false) ولا بيانات
            // المستخدم (فالشارة واللون مابيظهروش لحد ما فتش تاني يحصل صدفة).
            // نفس التلاتة موجودة في _useAndUnuseVipEvent داخل VipCenterBloc.
            di<VipCenterBloc>().add(const GetVipCenterEvent(isLoading: false));
            di<VipCenterBloc>().add(const GetVipBagEvent());
            UserCacheInvalidation.invalidate(MyDataModel.getInstance().id ?? -1);
            di<FetchUserDataBloc>().add(const FetchMyDataEvent(isLoading: false));
            // Buying a VIP puts its items on server side: the bag's cached marks are stale.
            unawaited(Places.call('bag.wear_changed', const <String, Object?>{}));

          },
        );
      },
    );
  }
}
