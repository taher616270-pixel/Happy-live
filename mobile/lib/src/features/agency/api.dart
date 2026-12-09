library agency_api;

import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/internal_slot.dart';
import 'package:general/src/features/agency/domain/entity/agency_host_report.dart';

/// What an addon draws as the floating button of the agency manager screen;
/// null means "nothing to show now" (e.g. the server hides it).
typedef AgencyFabBuilder = Widget? Function(BuildContext context);

/// The floating button of the agency manager screen. The screen draws none
/// itself; an addon (the host level) puts its button here, and with no addon
/// the screen has no floating button.
/// What an addon draws as the host center's target card for a host report; null means "not mine, draw the next or the tier card".
typedef AgencyTargetCardBuilder = Widget? Function(BuildContext context, AgencyHostReportEntity report);

/// The host center's target card under another target system than the tier ladder. The agency screen draws the tier card itself;
/// the targets addon (the unit system) puts its card here, and with no addon the tier card is all there is.
final agencyHostTargetCardSlot = InternalSlotPlace<AgencyTargetCardBuilder>(
  'agency.host.target_card',
  parent: 'agency',
);

final agencyManagerFabSlot = InternalSlotPlace<AgencyFabBuilder>(
  'agency.manager.fab',
  parent: 'agency',
);
