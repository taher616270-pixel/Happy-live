import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/search_manager/search_user_agency_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/component/withdraw/dollars_view.dart';
import 'package:general/src/core/index.dart';

/// The charge target picker (a user or a shipping agency, searched by public id) the charge screen asks for by the
/// `charge.target` key. Entry `agency`, data: `builder` (`PlaceWidgetBuilder`; the screen hands `userType`,
/// `agencyIdController`, `userIdController`, `amountController`, `onTransfer`, `dialogSubTitle`) and `pickedId`
/// (`String? Function()`, the id the user picked). The bloc is read when called, not when this is built.
final PlaceEntry agencyChargeTargetPicker = PlaceEntry(
  id: 'agency',
  data: {
    'pickedId': () => di<SearchUserAgencyBloc>().state.param?.id,
    'builder': (BuildContext context, Map<String, Object?> args) =>
        UserTypeContentWidget(
          userType: args['userType'] as ValueNotifier<int>,
          agencyIdController: args['agencyIdController'] as TextEditingController,
          userIdController: args['userIdController'] as TextEditingController,
          amountController: args['amountController'] as TextEditingController,
          onPressedTransfer: args['onTransfer'] as VoidCallback,
          isDollarsValue: false,
          dialogSubTitle: args['dialogSubTitle'] as String?,
        ),
  },
);
