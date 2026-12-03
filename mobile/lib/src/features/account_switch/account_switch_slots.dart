import 'package:general/src/features/account_switch/account_switch_routes.dart';
import 'package:general/src/features/account_switch/account_switch_strings.dart';
import 'package:flutter/material.dart';

import 'package:general/src/core/base/profile_header_action.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/ui/color_manager.dart';
import 'package:general/src/core/routes/routes.dart';
import 'package:easy_localization/easy_localization.dart';

/// App-switch slug of account switching.
const String accountSwitchFeature = 'account_switch';

/// The arrow next to the user's name in the profile header: opens the accounts
/// list. Drawn by every profile skin through [ProfileHeaderActions].
final ProfileHeaderAction accountSwitchHeaderAction = ProfileHeaderAction(
  id: 'account_switch',
  order: 10,
  feature: accountSwitchFeature,
  builder: (context) => Semantics(
    button: true,
    label: AccountSwitchStrings.switchAccountsTitle.tr(),
    excludeSemantics: true,
    child: Tooltip(
      message: AccountSwitchStrings.switchAccountsTitle.tr(),
      // a thumb-sized target (44x44 at least), not just the small arrow
      child: InkWell(
        key: const Key('profile.header.switch_account'),
        borderRadius: BorderRadius.circular(22),
        onTap: () => Navigator.pushNamed(context, AccountSwitchRoutes.page),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minWidth: 44, minHeight: 44),
          child: Center(
            child: Icon(
              Icons.keyboard_arrow_down_rounded,
              size: 22,
              color: ColorManager.textPrimary,
            ),
          ),
        ),
      ),
    ),
  ),
);

/// The "Switch Account" row of the settings screen.
const SettingsEntry accountSwitchSettingsEntry = SettingsEntry(
  id: 'account_switch',
  order: 10,
  feature: accountSwitchFeature,
  titleKey: AccountSwitchStrings.switchAccountsTitle,
  onTap: _openSwitchAccounts,
);

void _openSwitchAccounts(BuildContext context) =>
    Navigator.pushNamed(context, AccountSwitchRoutes.page);
