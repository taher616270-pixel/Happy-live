// The invitation screens with a repository that answers from memory: what the screen tests and the shots tool draw.

import 'package:general/src/core/index.dart';
import 'package:general/src/features/invitation/data/model/earn_invite_model.dart';
import 'package:general/src/features/invitation/data/model/invite_user_model.dart';
import 'package:general/src/features/invitation/domain/base_repo/invitation_base_repository.dart';
import 'package:general/src/features/invitation/invitation_module.dart';
import 'package:general/src/features/invitation/presentation/bloc/invite_bloc.dart';

const inviteRulesText = 'ادعُ أصدقاءك بكود الدعوة الخاص بك، وعندما يشحن أحدهم كوينز تحصل على نسبة من عملية الشحن تُضاف إلى دخل دعوتك.\n'
    'يمكنك استخراج دخلك إلى محفظتك في أي وقت، بحد أقصى لكل طلب.\n'
    'عمولتك تظهر في شاشة الدعوة بعد كل شحنة.';

/// The same paragraph for a user whose language is English (the server answers with `invitation_content_en`).
const inviteRulesTextEn = 'Invite your friends with your own invitation code. When one of them charges coins, you get a share of the charge, added to your invitation income.\n'
    'You can extract your income to your wallet at any time, up to a limit per request.\n'
    'Your commission shows on the invitation screen after each charge.';

/// The people the invitees list draws by default: whole rates, like a server whose commission is a whole percent.
const defaultInvitees = <InvitationUsersModel>[
  InvitationUsersModel(invitedId: '7316402', name: 'Omar Hassan', userCharge: 250000, parentPercentage: 10, date: '2026-10-28', image: ''),
  InvitationUsersModel(invitedId: '5520917', name: 'Mona Adel', userCharge: 48000, parentPercentage: 10, date: '2026-10-30', image: ''),
  InvitationUsersModel(invitedId: '9047235', name: 'Karim Fathy', userCharge: 0, parentPercentage: 10, date: '2026-11-02', image: ''),
];

class FakeInvitationRepo implements InvitationBaseRepository {
  FakeInvitationRepo({
    required this.income,
    this.rules = inviteRulesText,
    this.commissionPercent = 10,
    this.invitees = defaultInvitees,
  });

  final int income;

  /// The commission rate the summary answers (a decimal on a real server: 2.5).
  final num commissionPercent;

  /// The rows the invitees list answers with.
  final List<InvitationUsersModel> invitees;

  /// The rules paragraph: the server sends it in the user's language, so a shot in English draws an English one.
  final String rules;

  /// The codes the screen sent to the add-code call, in order.
  final codes = <String>[];

  @override
  ResultFuture<BaseResponse<String>> addInvitationCode({required String code}) async {
    codes.add(code);
    return const Right(BaseResponse<String>(success: true, message: 'Invitation code accepted.', data: null));
  }

  @override
  ResultFuture<BaseResponse<EarnInviteModel>> getMyEarnInvite() async => Right(BaseResponse<EarnInviteModel>(
        success: true,
        message: 'ok',
        data: EarnInviteModel(
          totalEarned: 184200,
          dayEarned: 3500,
          totalInvited: 37,
          dayInvited: 2,
          commissionPercent: commissionPercent,
          claimableIncome: income,
        ),
      ));

  @override
  ResultFuture<BaseResponse<List<InvitationUsersModel>>> getInviteUserList() async =>
      Right(BaseResponse<List<InvitationUsersModel>>(success: true, message: 'ok', data: invitees));

  @override
  ResultFuture<BaseResponse<String>> explainInvitation() async => Right(BaseResponse<String>(success: true, message: 'ok', data: rules));

  @override
  dynamic noSuchMethod(Invocation i) => throw UnimplementedError('${i.memberName} is not drawn by the invitation screens');
}

/// What the scripted server answers to a request it refuses: the 422 the server sends, with the reason in `message`.
class Refusal {
  const Refusal(this.sentence);
  final String sentence;
}

/// The network, scripted. Everything above it is the real thing (the module's use cases, repository and data source), so a screen or a
/// model is tested on the bodies the server sends. Each URL answers from its queue in order (the last answer repeats): a body is a 200, a
/// [Refusal] the 422 of the server. Keys read `GET /invitations/summary` (the end of the path is enough).
class ScriptedServer implements DioFactory {
  ScriptedServer(this._answers);

  final Map<String, List<Object>> _answers;

  Future<Response<dynamic>> _reply(String method, String path) async {
    final key = _answers.keys.firstWhere(
      (k) => k.startsWith('$method ') && path.endsWith(k.substring(method.length + 1)),
      orElse: () => throw StateError('$method $path is not scripted'),
    );
    final queue = _answers[key]!;
    final next = queue.length > 1 ? queue.removeAt(0) : queue.first;
    final request = RequestOptions(path: path);
    if (next is Refusal) {
      throw DioException(
        requestOptions: request,
        type: DioExceptionType.badResponse,
        response: Response<dynamic>(requestOptions: request, statusCode: 422, data: {
          'success': false,
          'message': next.sentence,
          'data': {'status': 'empty', 'claimed': 0},
          'paginates': null,
        }),
      );
    }
    return Response<dynamic>(requestOptions: request, statusCode: 200, data: next);
  }

  @override
  Future<Response<dynamic>> get(
    String path, {
    Map<String, dynamic>? queryParameters,
    Options? options,
    Map<String, dynamic>? headers,
    bool forceRefresh = false,
    Duration? cacheDuration,
    ProgressCallback? onSendProgress,
    CancelToken? cancelToken,
  }) =>
      _reply('GET', path);

  @override
  Future<Response<dynamic>> post(
    String path, {
    dynamic data,
    Map<String, dynamic>? queryParameters,
    Options? options,
    Map<String, dynamic>? headers,
    ProgressCallback? onSendProgress,
  }) =>
      _reply('POST', path);

  @override
  dynamic noSuchMethod(Invocation i) => throw UnimplementedError('${i.memberName} is not part of the invitation screens');
}

/// The invitation module on the DI container over [server]: the real use cases, repository and data source.
Future<void> registerInvitationOver(ScriptedServer server) async {
  await di.reset();
  di.registerSingleton<DioFactory>(server);
  InvitationModule().registerDependencies(di);
}

/// The invitation module on the DI container, answering from [FakeInvitationRepo] (returned, to read what the screen sent), with the two
/// requests the screen opens with sent.
Future<FakeInvitationRepo> registerFakeInvitation({
  int income = 12500,
  String rules = inviteRulesText,
  num commissionPercent = 10,
  List<InvitationUsersModel> invitees = defaultInvitees,
}) async {
  await di.reset();
  InvitationModule().registerDependencies(di);
  di.unregister<InvitationBaseRepository>();
  final repo = FakeInvitationRepo(income: income, rules: rules, commissionPercent: commissionPercent, invitees: invitees);
  di.registerSingleton<InvitationBaseRepository>(repo);
  di<SendInviteBloc>()
    ..add(GetMyEarnInviteEvent())
    ..add(ExplainInviteEvent());
  return repo;
}
