import 'package:flutter/material.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/onboarding/onboarding_routes.dart';
import 'package:general/src/features/onboarding/onboarding_store.dart';
import 'package:general/src/features/onboarding/presentation/on_boarding_screen.dart';

/// The intro pages shown once before the welcome page. Installed: the splash
/// and the language screen open them while [OnboardingStore.isDone] is false.
/// Not installed: they go straight to the welcome page.
class OnboardingModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    firstRunSteps.register(FirstRunStep(
      id: 'onboarding',
      order: 10,
      route: OnboardingRoutes.screen,
      isDone: () => OnboardingStore.isDone,
    ));
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    if (settings.name != OnboardingRoutes.screen) return null;
    return MaterialPageRoute(
      settings: settings,
      builder: (_) => const OnBoardingScreen(),
    );
  }
}
