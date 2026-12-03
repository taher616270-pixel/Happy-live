import 'package:general/src/core/index.dart';

/// The address the server sees: trimmed and lower-cased (it normalises the same
/// way, this only keeps what is shown and what is sent identical).
String normalizeEmail(String raw) => raw.trim().toLowerCase();

/// Same rule the server applies: plain printable ASCII, one `@`, a dot in the domain.
bool isPlainEmail(String raw) {
  final value = raw.trim();
  if (value.length > 255) return false;
  if (RegExp(r'[^\x21-\x7E]|["<>,;]').hasMatch(value)) return false;
  return RegExp(r'^[^@]+@[^@.]+(\.[^@.]+)+$').hasMatch(value);
}

const int minEmailPasswordLength = 8;

class EmailCredentials extends Equatable {
  final String email;
  final String password;

  /// Sent as `is_multi`: true when the sign-in only ADDS an account (account
  /// switching), so the server refuses the account already signed in.
  final bool isMulti;

  const EmailCredentials({
    required this.email,
    required this.password,
    this.isMulti = false,
  });

  @override
  List<Object?> get props => [email, password, isMulti];
}

/// Step two of sign-up. [password] is the one typed on the sign-up screen; it
/// travels from that screen to this request in memory only.
class EmailVerifyParams extends Equatable {
  final String email;
  final String code;
  final String password;

  const EmailVerifyParams({
    required this.email,
    required this.code,
    required this.password,
  });

  @override
  List<Object?> get props => [email, code, password];
}

/// Step two of the password reset ([password] is the NEW one).
class EmailResetParams extends Equatable {
  final String email;
  final String code;
  final String password;

  const EmailResetParams({
    required this.email,
    required this.code,
    required this.password,
  });

  @override
  List<Object?> get props => [email, code, password];
}
