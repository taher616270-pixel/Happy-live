import 'package:general/src/core/index.dart';

/// Endpoints owned by this feature (moved out of the base constants).
abstract final class SpecialMessageEndPoints {
  static const String getConfigKey = "${EndPoints.baseURL}/config/keys-values";
  static const specialMessage = "${EndPoints.baseURL}/special-message";
}
