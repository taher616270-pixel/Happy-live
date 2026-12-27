import 'package:general/src/core/index.dart';

/// Colors owned by the agency feature (moved out of the base constants).
abstract final class AgencyColors {
  static Color get greenChat1 => AppRole.success;
  static Color get darkPink => ColorManager.role.secondary;
  static Color get lightGrey => AppRole.border;

  static Color get gold3 => AppRole.amber;
}
