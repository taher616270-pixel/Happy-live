import 'package:general/src/core/index.dart';

/// What a sign-in with a provider (Google, Apple, Huawei) knows about the person, to prefill the form with: the provider's
/// `type`, its `data` (the name and photo the method reads) and whether the age is still missing. Built from whatever the sign-in
/// hands over in the `thirdParty` arg: a map with those keys, or an object that has them.
class SignInPrefill extends Equatable {
  final dynamic data;
  final String? type;
  final bool? isAgeNotComplete;
  const SignInPrefill({required this.data, this.type, this.isAgeNotComplete});

  static SignInPrefill? from(Object? source) {
    if (source == null) return null;
    if (source is SignInPrefill) return source;
    if (source is Map) {
      return SignInPrefill(data: source['data'], type: source['type'] as String?, isAgeNotComplete: source['isAgeNotComplete'] as bool?);
    }
    try {
      final dynamic object = source;
      return SignInPrefill(data: object.data, type: object.type as String?, isAgeNotComplete: object.isAgeNotComplete as bool?);
    } on NoSuchMethodError {
      return null;
    }
  }

  @override
  List<Object?> get props => [data, type, isAgeNotComplete];
}
