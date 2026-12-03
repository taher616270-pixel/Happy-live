import 'package:general/src/features/daily_prize/daily_prize_strings.dart';
import 'package:general/src/features/daily_prize/daily_prize_assets.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/daily_prize/data/data_source/daily_prize_remote_data_source.dart';
import 'package:general/src/features/daily_prize/data/repo_imp/daily_prize_repo_imp.dart';
import 'package:general/src/features/daily_prize/domain/base_repo/daily_prize_base_repository.dart';
import 'package:general/src/features/daily_prize/domain/use_case/daily_prizes_use_case.dart';
import 'package:general/src/features/daily_prize/domain/use_case/open_daily_prizes_use_case.dart';
import 'package:general/src/features/daily_prize/presentation/bloc/daily_prizes_bloc.dart';
import 'package:general/src/features/daily_prize/presentation/view/daily_prize_dialog.dart';

/// Id of the daily check-in row in the profile menu.
const String dailyPrizeMenuEntryId = 'daily_prize';

/// Opens the check-in dialog when the prizes are loaded; otherwise asks the
/// bloc to load them and tells the user to try again (the behaviour every
/// skin's hard-coded check-in row had).
void openDailyPrize() {
  final context = SafeNavigator.context;
  if (context == null) return;
  if (di<DailyPrizesBloc>().state.requestStateGetPrize.isLoaded) {
    AppDialog.open(
      context: context,
      builder: (_) => const Dialog(
        backgroundColor: ColorManager.transparent,
        child: DailyPrizeDialog(isNeedCompleteInfoDialog: false),
      ),
    );
  } else {
    di<DailyPrizesBloc>().add(GetDailyPrizesEvent(context: context));
    AppToast.success(navKey.currentContext, DailyPrizeStrings.noGift.tr());
  }
}

final ProfileMenuEntry dailyPrizeMenuEntry = ProfileMenuEntry(
  id: dailyPrizeMenuEntryId,
  order: 10,
  feature: 'daily_prize',
  titleKey: DailyPrizeStrings.checkIn,
  iconKey: 'daily_prize.menu.icon',
  iconBuilder: (_) => ImageWidget(
    image: DailyPrizeAssets.dailyPrize,
    height: 30,
    width: 30,
    boxFit: BoxFit.contain,
  ),
  onTap: (_) => openDailyPrize(),
  hasDot: true,
);

/// Id of the "home was shown" hook that preloads the prizes.
const String dailyPrizeHomeHookId = 'daily_prize';

final HomeShownHook dailyPrizeHomeHook = HomeShownHook(
  id: dailyPrizeHomeHookId,
  order: 10,
  feature: 'daily_prize',
  run: (ctx) {
    final bloc = di<DailyPrizesBloc>();
    if (!bloc.state.requestStateGetPrize.isLoaded) {
      bloc.add(GetDailyPrizesEvent(context: ctx));
    }
  },
);

/// The daily check-in feature (slug `daily_prize`): its use cases and bloc,
/// its row in the profile menu (every skin draws [profileMenuEntries]) and the
/// hook that preloads the prizes once the home is shown. It owns its data source
/// and repository (the two endpoints of the check-in).
class DailyPrizeModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    di.registerLazySingleton<DailyPrizeRemoteDataSource>(
        () => DailyPrizeRemoteDataSourceImp(di()));
    di.registerLazySingleton<DailyPrizeBaseRepository>(
        () => DailyPrizeRepositoryImp(remoteDataSource: di()));
    di.registerLazySingleton(() => DailyPrizesUseCase(di()));
    di.registerLazySingleton(() => OpenDailyPrizeUC(di()));
    di.registerLazySingleton<DailyPrizesBloc>(() =>
        DailyPrizesBloc(dailyPrizesUseCase: di(), openDailyPrizeUC: di()));
    profileMenuEntries.register(dailyPrizeMenuEntry);
    homeShownHooks.register(dailyPrizeHomeHook);
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}
