import 'dart:async';
import 'dart:io';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/features/auth/presentation/splash/config_app/config_app_bloc.dart';

class SplashPage extends StatefulWidget {
  const SplashPage({super.key});

  @override
  State<SplashPage> createState() => _SplashPageState();
}

class _SplashPageState extends State<SplashPage> {
  bool _hasNavigated = false;
  StreamSubscription<ConfigAppState>? _configSubscription;

  @override
  void initState() {
    super.initState();
    // Browser builds have no dart:io platform identity.
    if (kIsWeb) {
      ConstantsManager.devicePlatform = StringManager.web;
    } else if (Platform.isAndroid) {
      ConstantsManager.devicePlatform = StringManager.android;
    } else if (Platform.isIOS) {
      ConstantsManager.devicePlatform = StringManager.ios;
    }

    di<ConfigAppBloc>().add(
      ConfigAppEvent(
        devicePLATFORM: ConstantsManager.devicePlatform,
        versionApp: ConstantsManager.appVersionCode.toString(),
      ),
    );

    // Listen for config response and then navigate
    _listenToConfigAndNavigate();
  }

  void _listenToConfigAndNavigate() {
    final configBloc = di<ConfigAppBloc>();

    // Check if already loaded/error
    if (configBloc.state.requestState.isLoaded ||
        configBloc.state.requestState.isEmpty ||
        configBloc.state.requestState.isError) {
      if (!_hasNavigated) {
        _hasNavigated = true;
        context.read<SplashBloc>().add(const SplashNavigationEvent());
      }
      return;
    }

    // Listen for state changes
    _configSubscription = configBloc.stream.listen((state) {
      if (state.requestState.isLoaded ||
          state.requestState.isEmpty ||
          state.requestState.isError) {
        if (!_hasNavigated) {
          _hasNavigated = true;
          context.read<SplashBloc>().add(const SplashNavigationEvent());
        }
        _configSubscription?.cancel();
      }
    });
  }

  @override
  void dispose() {
    _configSubscription?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<SplashBloc, SplashState>(
      buildWhen: (prev, curr) => prev != curr,
      builder: (context, state) {
        return Scaffold(
          // Per-variant page fill (dark navy on the default identity) — a
          // hardcoded white splash flashed a white page before every launch
          // of the all-dark default theme.
          backgroundColor: ColorManager.scaffoldBg,
          body: SizedBox(
            width: MediaQuery.sizeOf(context).width,
            height: MediaQuery.sizeOf(context).height,
            child: Column(
              mainAxisAlignment: MainAxisAlignment.start,
              crossAxisAlignment: CrossAxisAlignment.center,
              children: [
                AppSpace.hero.hBox,
                Image.asset(AssetsManager.logo, height: 150.h, width: 150.w),
                const Spacer(),
                SizedBox(
                  height: 100.h,
                  child: const AppLoading(size: 50),
                ),
                TextWidget(
                  StringManager.loadingSomeResources,
                  style: context.bodySmall.w400.colorExt(
                    ColorManager.secondaryText,
                  ),
                ),
                AppSpace.xxxl.hBox,
              ],
            ),
          ),
        );
      },
    );
  }
}
