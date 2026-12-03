import 'package:general/src/features/advanced_login/account_binding_end_points.dart';
import 'package:google_sign_in/google_sign_in.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/advanced_login/google/data/google_failures.dart';
import 'package:general/src/features/advanced_login/google/data/google_sign_in_factory.dart';
import 'package:general/src/features/advanced_login/advanced_login_strings.dart';

/// Linking a Google account to the signed-in account: the account picker, then the server's `account/bind`.
class GoogleBindDataSource {
  GoogleBindDataSource({required this.dio, GoogleSignIn Function()? googleSignIn})
      : _googleSignIn = googleSignIn ?? GoogleSignInFactory.create;

  final DioFactory dio;
  final GoogleSignIn Function() _googleSignIn;

  /// The server's message once the account is linked. Throws a [DefaultError] with the person's words when the picker is
  /// cancelled, fails, or gives no id token.
  Future<String> bind() async {
    final GoogleSignInAccount? account;
    try {
      account = await _googleSignIn().signIn();
    } on PlatformException catch (error) {
      throw googleFailureOf(error);
    }
    if (account == null) {
      throw googleFailure(AdvancedLoginStrings.failed);
    }
    // The server takes the Google account from this token, not from the id the app claims: an id alone would let anyone bind
    // someone else's Google.
    final idToken = (await account.authentication).idToken ?? '';
    if (idToken.isEmpty) {
      throw googleFailure(AdvancedLoginStrings.failed);
    }
    final response = await dio.post(
      AccountBindingEndPoints.bind,
      data: {'id_token': idToken, 'google_id': account.id},
    );
    return response.data['message'];
  }
}
