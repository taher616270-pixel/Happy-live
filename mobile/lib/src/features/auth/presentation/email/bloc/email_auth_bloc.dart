import 'package:general/src/core/base/account_deleted.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/domain/entities/email_auth_params.dart';
import 'package:general/src/features/auth/domain/use_cases/email_auth_use_cases.dart';
import 'package:general/src/features/auth/data/model/login_result_model.dart';

/// Which request of the email flow a state belongs to, so each screen reacts
/// only to its own step.
enum EmailAuthStep { login, register, verify, forgot, reset, probe }

sealed class EmailAuthEvent extends Equatable {
  const EmailAuthEvent();

  @override
  List<Object?> get props => const [];
}

class EmailLoginSubmitted extends EmailAuthEvent {
  const EmailLoginSubmitted({required this.email, required this.password});

  final String email;
  final String password;
}

/// Sign-up answered success and the server did not say whether a code is
/// coming: try the sign-in once. Its refusal is not an error, it means the
/// code screen is next.
class EmailLoginProbeSubmitted extends EmailAuthEvent {
  const EmailLoginProbeSubmitted({required this.email, required this.password});

  final String email;
  final String password;
}

/// The person chose to bring the deleted account back: the server answers like a sign-in, so the session opens.
class EmailRestoreSubmitted extends EmailAuthEvent {
  const EmailRestoreSubmitted({required this.email, required this.password});

  final String email;
  final String password;
}

class EmailRegisterSubmitted extends EmailAuthEvent {
  const EmailRegisterSubmitted({required this.email, required this.password});

  final String email;
  final String password;
}

/// [password] is the sign-up password carried here from the sign-up screen.
class EmailVerifySubmitted extends EmailAuthEvent {
  const EmailVerifySubmitted({
    required this.email,
    required this.code,
    required this.password,
  });

  final String email;
  final String code;
  final String password;
}

class EmailForgotSubmitted extends EmailAuthEvent {
  const EmailForgotSubmitted({required this.email});

  final String email;
}

class EmailResetSubmitted extends EmailAuthEvent {
  const EmailResetSubmitted({
    required this.email,
    required this.code,
    required this.password,
  });

  final String email;
  final String code;
  final String password;
}

/// What the screens see. It never holds a password: passwords live in the text
/// fields and in the request in flight, nowhere else.
class EmailAuthState extends Equatable {
  const EmailAuthState({
    this.requestState = RequestState.idle,
    this.step,
    this.message = '',
    this.session,
    this.deletedAccount,
  });

  final RequestState requestState;
  final EmailAuthStep? step;
  final String message;

  /// Set when a sign-in or a confirmed sign-up opened a session.
  final LoginResultModel? session;

  /// Set when the sign-in was refused because the account is deleted but can come back: the screen asks the person to restore it.
  final AccountDeletedNotice? deletedAccount;

  bool get isLoading => requestState == RequestState.loading;

  bool succeeded(EmailAuthStep s) =>
      requestState == RequestState.loaded && step == s;

  @override
  List<Object?> get props => [requestState, step, message, session, deletedAccount];
}

/// The text a screen shows for a refused step: a translation key (the toast
/// calls `.tr()`), never the English the server or the transport layer made up.
/// A message the server wrote for a specific refusal passes through as it is.
String emailErrorMessage(EmailAuthStep step, NetworkExceptions e) {
  if (e is ServiceUnavailable) return StringManager.emailNotAvailableNow;
  if (e is TooManyRequests) return StringManager.tooManyEmailAttempts;
  if (e is UnprocessableEntity &&
      (step == EmailAuthStep.login || step == EmailAuthStep.probe)) {
    return StringManager.wrongEmailOrPassword;
  }
  return NetworkExceptions.getErrorMessage(e);
}

class EmailAuthBloc extends Bloc<EmailAuthEvent, EmailAuthState> {
  EmailAuthBloc({
    required EmailLoginUC loginUC,
    required EmailRegisterUC registerUC,
    required EmailVerifyUC verifyUC,
    required EmailForgotUC forgotUC,
    required EmailResetUC resetUC,
    required EmailRestoreUC restoreUC,
  })  : _login = loginUC,
        _register = registerUC,
        _verify = verifyUC,
        _forgot = forgotUC,
        _reset = resetUC,
        _restore = restoreUC,
        super(const EmailAuthState()) {
    on<EmailLoginSubmitted>(_onLogin);
    on<EmailRegisterSubmitted>(_onRegister);
    on<EmailLoginProbeSubmitted>(_onProbe);
    on<EmailVerifySubmitted>(_onVerify);
    on<EmailForgotSubmitted>(_onForgot);
    on<EmailResetSubmitted>(_onReset);
    on<EmailRestoreSubmitted>(_onRestore);
  }

  final EmailLoginUC _login;
  final EmailRegisterUC _register;
  final EmailVerifyUC _verify;
  final EmailForgotUC _forgot;
  final EmailResetUC _reset;
  final EmailRestoreUC _restore;

  void _loading(Emitter<EmailAuthState> emit, EmailAuthStep step) =>
      emit(EmailAuthState(requestState: RequestState.loading, step: step));

  void _failed(
      Emitter<EmailAuthState> emit, EmailAuthStep step, NetworkExceptions e) {
    emit(EmailAuthState(
      requestState: RequestState.error,
      step: step,
      message: emailErrorMessage(step, e),
    ));
  }

  Future<void> _onLogin(
      EmailLoginSubmitted event, Emitter<EmailAuthState> emit) async {
    _loading(emit, EmailAuthStep.login);
    final result = await _login(
        EmailCredentials(email: event.email, password: event.password));
    result.fold(
      (left) {
        final deleted = AccountDeletedNotice.from(left);
        if (deleted != null) {
          emit(EmailAuthState(
            requestState: RequestState.error,
            step: EmailAuthStep.login,
            message: emailErrorMessage(EmailAuthStep.login, left),
            deletedAccount: deleted,
          ));
          return;
        }
        _failed(emit, EmailAuthStep.login, left);
      },
      (right) => emit(EmailAuthState(
        requestState: RequestState.loaded,
        step: EmailAuthStep.login,
        message: right.message,
        session: right.data,
      )),
    );
  }

  Future<void> _onProbe(
      EmailLoginProbeSubmitted event, Emitter<EmailAuthState> emit) async {
    _loading(emit, EmailAuthStep.probe);
    final result = await _login(
        EmailCredentials(email: event.email, password: event.password));
    result.fold(
      (left) => _failed(emit, EmailAuthStep.probe, left),
      (right) => emit(EmailAuthState(
        requestState: RequestState.loaded,
        step: EmailAuthStep.probe,
        message: right.message,
        session: right.data,
      )),
    );
  }

  Future<void> _onRegister(
      EmailRegisterSubmitted event, Emitter<EmailAuthState> emit) async {
    _loading(emit, EmailAuthStep.register);
    final result = await _register(
        EmailCredentials(email: event.email, password: event.password));
    result.fold(
      (left) => _failed(emit, EmailAuthStep.register, left),
      (right) => emit(EmailAuthState(
        requestState: RequestState.loaded,
        step: EmailAuthStep.register,
        message: right.message,
      )),
    );
  }

  Future<void> _onVerify(
      EmailVerifySubmitted event, Emitter<EmailAuthState> emit) async {
    _loading(emit, EmailAuthStep.verify);
    final result = await _verify(EmailVerifyParams(
        email: event.email, code: event.code, password: event.password));
    result.fold(
      (left) => _failed(emit, EmailAuthStep.verify, left),
      (right) => emit(EmailAuthState(
        requestState: RequestState.loaded,
        step: EmailAuthStep.verify,
        message: right.message,
        session: right.data,
      )),
    );
  }

  Future<void> _onForgot(
      EmailForgotSubmitted event, Emitter<EmailAuthState> emit) async {
    _loading(emit, EmailAuthStep.forgot);
    final result = await _forgot(event.email);
    result.fold(
      (left) => _failed(emit, EmailAuthStep.forgot, left),
      (right) => emit(EmailAuthState(
        requestState: RequestState.loaded,
        step: EmailAuthStep.forgot,
        message: right.message,
      )),
    );
  }

  Future<void> _onReset(
      EmailResetSubmitted event, Emitter<EmailAuthState> emit) async {
    _loading(emit, EmailAuthStep.reset);
    final result = await _reset(EmailResetParams(
        email: event.email, code: event.code, password: event.password));
    result.fold(
      (left) => _failed(emit, EmailAuthStep.reset, left),
      (right) => emit(EmailAuthState(
        requestState: RequestState.loaded,
        step: EmailAuthStep.reset,
        message: right.message,
      )),
    );
  }

  Future<void> _onRestore(
      EmailRestoreSubmitted event, Emitter<EmailAuthState> emit) async {
    _loading(emit, EmailAuthStep.login);
    final result = await _restore(
        EmailCredentials(email: event.email, password: event.password));
    result.fold(
      (left) => _failed(emit, EmailAuthStep.login, left),
      (right) => emit(EmailAuthState(
        requestState: RequestState.loaded,
        step: EmailAuthStep.login,
        message: right.message,
        session: right.data,
      )),
    );
  }
}
