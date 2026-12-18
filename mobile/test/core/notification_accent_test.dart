import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/services/notification/notification_service.dart';

import '../support/panel_colors_fixture.dart';

/// The app holds no fixed colour, and that includes the accent of its notifications on Android. A local
/// notification (upload progress, one that opens a screen) takes `primary` of the colours in force; with no colours on the phone it
/// takes none and the system draws its own. A push the system shows itself takes its accent from the push (the server's
/// `android.notification.color`), because it is drawn before any app code runs.
///
/// Mutation: drop `color: accent` from either builder, or make `accent` return a literal, and one of these goes red.
void main() {
  setUp(() {
    ConstantsManager.appDisplayName = 'App';
    AppThemeMode.setForTest(ThemeChoice.light);
  });
  tearDown(() => AppThemeMode.setForTest(null));

  Map<String, dynamic> panel(String lightPrimary, String darkPrimary) {
    final answer = panelColorsFixture();
    (answer['light'] as Map)['primary'] = lightPrimary;
    (answer['dark'] as Map)['primary'] = darkPrimary;
    return answer;
  }

  test('both local notifications take the primary of the colours in force, in the look in force', () {
    PanelColors.resetForTest();
    PanelColors.install(panel('#C81E5A', '#2E86DE'));

    expect(NotificationService.openDetails().color, const Color(0xFFC81E5A));
    expect(NotificationService.progressDetails(40).color, const Color(0xFFC81E5A));

    AppThemeMode.setForTest(ThemeChoice.dark);
    expect(NotificationService.openDetails().color, const Color(0xFF2E86DE));
    expect(NotificationService.progressDetails(40).color, const Color(0xFF2E86DE));
  });

  test('a panel change reaches the next notification, not only the next start', () {
    PanelColors.resetForTest();
    PanelColors.install(panel('#C81E5A', '#C81E5A'));
    expect(NotificationService.openDetails().color, const Color(0xFFC81E5A));
    PanelColors.install(panel('#118833', '#118833'));
    expect(NotificationService.openDetails().color, const Color(0xFF118833));
  });

  test('with no colours on the phone the notification asks for none (the system draws its own)', () {
    PanelColors.resetForTest();
    expect(NotificationService.accent, isNull);
    expect(NotificationService.openDetails().color, isNull);
    expect(NotificationService.progressDetails(0).color, isNull);
  });

  test('the progress notification keeps what it was: ongoing, silent on update, with its number', () {
    final details = NotificationService.progressDetails(40, channelDescription: 'Uploads');
    expect(details.showProgress, isTrue);
    expect(details.progress, 40);
    expect(details.maxProgress, 100);
    expect(details.ongoing, isTrue);
    expect(details.onlyAlertOnce, isTrue);
    expect(details.channelDescription, 'Uploads');
    expect(NotificationService.openDetails(channelDescription: 'Open').channelDescription, 'Open');
  });
}
