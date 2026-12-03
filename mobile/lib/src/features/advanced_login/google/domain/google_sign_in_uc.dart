import 'package:general/src/core/index.dart';
import 'package:general/src/features/advanced_login/google/data/google_model.dart';
import 'package:general/src/features/advanced_login/google/data/google_sign_in_data_source.dart';

/// Google sign-in: pick the account, send its id token to the server's `google` login, answer with the session.
/// [isMulti] is "add account": the server then refuses the account already signed in.
class SignInWithGoogleUC {
  SignInWithGoogleUC(this._source);

  final GoogleSignInDataSource _source;

  ResultFuture<BaseResponse<GoogleModel>> call({bool isMulti = false}) =>
      execute<BaseResponse<GoogleModel>>(() => _source.signIn(isMulti: isMulti));
}
