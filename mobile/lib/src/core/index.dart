library index;

// Global
export 'package:general/src/core/base/public_id.dart';
export 'package:general/src/core/base/active_sessions.dart';
export 'package:general/main.dart';
export 'package:general/src/core/network/dio_factory.dart';
export 'package:flutter/material.dart';
export 'package:flutter/services.dart';
export 'package:flutter/foundation.dart';
export 'package:flutter_screenutil/flutter_screenutil.dart';
export 'package:flutter_localizations/flutter_localizations.dart';
export 'package:dio/dio.dart';
export 'package:get_it/get_it.dart';
export 'package:dartz/dartz.dart' hide State;
export 'package:easy_localization/easy_localization.dart' hide TextDirection;
export 'package:equatable/equatable.dart';
export 'package:flutter_svg/flutter_svg.dart';
export 'package:flutter_bloc/flutter_bloc.dart';
export 'package:general/src/core/ui/ui.dart';
export 'package:hive_flutter/hive_flutter.dart';
export 'package:image_picker/image_picker.dart';
export 'package:general/src/core/model/my_data_model.dart';
export 'package:general/src/core/widgets/user_image.dart';
export 'package:general/src/core/widgets/support_contact_buttons.dart';
export 'package:general/src/core/base/support_contact.dart';
export 'package:general/src/core/widgets/initials_avatar.dart';
export 'package:general/src/core/widgets/person_placeholder.dart';
export 'package:general/src/core/widgets/gradient_name_text.dart';
export 'package:general/src/core/base/place_widget.dart';
export 'package:general/src/core/base/notification_inbox.dart';
export 'package:general/src/core/widgets/public_id/public_id_view.dart';
export 'package:general/src/core/widgets/public_id/public_id_input.dart';
export 'package:general/src/core/widgets/identity/identity_slots.dart';
export 'package:general/src/core/widgets/identity/identity_chip.dart';
export 'package:general/src/core/widgets/identity/identity_row.dart';
export 'package:general/src/core/widgets/identity/identity_blocks.dart';
export 'package:general/src/core/widgets/identity/identity_block.dart';
export 'package:general/src/core/widgets/identity/identity_header_block.dart';
export 'package:general/src/core/widgets/identity/identity_tags.dart';
export 'package:general/src/core/widgets/identity/identity_directory.dart';
export 'package:general/src/core/widgets/identity/identity_attribute_provider.dart';
export 'package:general/src/core/widgets/identity/identity_loaded.dart';
export 'package:general/src/core/widgets/identity/identity_mark_box.dart';
export 'package:general/src/core/widgets/directional_chevron.dart';
//cache
export 'package:general/src/core/widgets/cache/cache_image_widget.dart';
export 'package:general/src/core/widgets/cache/cache_svg_widget.dart';
export 'package:general/src/core/widgets/image_view_widget.dart';
// Core
// base
export 'package:general/src/core/base/base_use_case.dart';
export 'package:general/src/core/base/base_response.dart';
export 'package:general/src/core/base/base_repository.dart';
export 'package:general/src/core/app.dart';
export 'package:general/src/core/base/handle_return.dart';
export 'package:general/src/core/base/session_end_notice.dart';
export 'package:general/src/core/base/ban_notice.dart';
// constants
export 'package:general/src/core/constants/enums.dart';
export 'package:general/src/core/constants/extensions.dart';
export 'package:general/src/core/ui/color_manager.dart';
export 'package:general/src/core/ui/legacy_colors.dart';
export 'package:general/src/core/ui/panel_colors.dart';
export 'package:general/src/core/constants/theme/light_theme.dart';
export 'package:general/src/core/constants/asset_manager.dart';
export 'package:general/src/core/constants/string_manager.dart';
export 'package:general/src/core/constants/end_points.dart';
export 'package:general/src/core/constants/constants_manager.dart';
// utils
export 'package:general/src/core/utils/methods.dart';
export 'package:general/src/core/utils/app_num.dart';
export 'package:general/src/core/utils/text_sanitizer.dart';
// network
export 'package:general/src/core/network/network_exceptions.dart';
export 'package:general/src/core/network/network_failure.dart';
export 'package:general/src/core/network/api_client.dart';
export 'package:general/src/core/network/swallowed.dart';
export 'package:general/src/core/network/failure_message.dart';
// services
export 'package:general/src/core/services/dependency_injection_service.dart';
export 'package:general/src/core/services/ban_service.dart';
export 'package:general/src/core/cache/base_cache_clearers.dart';
export 'package:general/src/core/cache/cache_space.dart';
export 'package:general/src/core/utils/cache/hive_manager.dart';
export 'package:general/src/core/utils/cache/keys_manager.dart';
export 'package:general/src/core/utils/cache/secure_token_store.dart';

// routes
export 'package:general/src/core/routes/routes_manager.dart';
// first start (colours + texts behind one neutral screen)
export 'package:general/src/core/boot/app_boot.dart';
export 'package:general/src/core/boot/boot_screen.dart';
// language
export 'package:general/src/core/language/app_language.dart';
export 'package:general/src/core/language/language_bundles.dart';
export 'package:general/src/core/language/language_boot.dart';
export 'package:general/src/core/language/language_catalog.dart';
export 'package:general/src/core/theme/app_look.dart';
export 'package:general/src/core/theme/app_theme_mode.dart';

// translations
export 'package:general/src/core/translations/locale_keys.dart';
// widgets
export 'package:general/src/core/widgets/app_bar_widget.dart';
export 'package:general/src/core/widgets/image_widget.dart';
export 'package:general/src/core/app_settings/remote_icons.dart';
export 'package:general/src/core/widgets/nav_bar_icon.dart';
export 'package:general/src/core/widgets/text_widget.dart';
export 'package:general/src/core/widgets/refresh_indicator_widget.dart';
export 'package:general/src/core/widgets/background_widget.dart';
export 'package:general/src/core/widgets/region_background.dart';

//parameters
export 'package:general/src/core/base/parameters.dart';
// app-shell bloc
export 'package:general/src/core/bloc/layout_bloc.dart';

