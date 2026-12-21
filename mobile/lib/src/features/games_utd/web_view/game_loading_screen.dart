import 'package:general/src/features/games/presentation/home_actions/games_home_action.dart';
import 'package:general/src/features/games_utd/games_utd_strings.dart';
import 'dart:math' as math show pi;
import 'package:general/src/core/index.dart';

class GameLoadingScreen extends StatefulWidget {
  const GameLoadingScreen({super.key});

  @override
  State<GameLoadingScreen> createState() => _GameLoadingScreenState();
}

class _GameLoadingScreenState extends State<GameLoadingScreen>
    with TickerProviderStateMixin {
  late final AnimationController pulseController;
  late final AnimationController rotateController;
  late final AnimationController glowController;

  @override
  void initState() {
    super.initState();

    pulseController = AnimationController(
      vsync: this,
      duration: const Duration(seconds: 2),
    )..repeat(reverse: true);

    rotateController = AnimationController(
      vsync: this,
      duration: const Duration(seconds: 6),
    )..repeat();

    glowController = AnimationController(
      vsync: this,
      duration: const Duration(seconds: 3),
    )..repeat(reverse: true);
  }

  @override
  void dispose() {
    pulseController.dispose();
    rotateController.dispose();
    glowController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      showAppBar: false,
      body: Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Stack(
              alignment: Alignment.center,
              children: [
                AnimatedBuilder(
                  animation: rotateController,
                  builder: (context, _) {
                    return Transform.rotate(
                      angle: rotateController.value * 2 * math.pi,
                      child: CustomPaint(
                        painter: _CircularArcPainter(),
                        size: const Size(150, 150),
                      ),
                    );
                  },
                ),

                AnimatedBuilder(
                  animation: glowController,
                  builder: (context, _) {
                    final glow = 0.4 + glowController.value * 0.6;
                    return Container(
                      width: 80 + glowController.value * 10,
                      height: 80 + glowController.value * 10,
                      decoration: BoxDecoration(
                        shape: BoxShape.circle,
                        boxShadow: [
                          BoxShadow(
                            color: AppRole.accent.withValues(alpha: glow),
                            blurRadius: 30,
                            spreadRadius: 5,
                          ),
                        ],
                        color: AppRole.surface,
                      ),
                      child: const Padding(
                        padding: EdgeInsets.all(AppSpace.md),
                        child: GamesIcon(size: 96),
                      ),
                    );
                  },
                ),
              ],
            ),
            AppSpace.section.hBox,

            FadeTransition(
              opacity: Tween<double>(
                begin: 0.8,
                end: 1,
              ).animate(pulseController),
              child: TextWidget(
                GamesUtdStrings.loadingGame,
                style: AppText.heading(context),
              ),
            ),

            AppSpace.xl.hBox,

            AnimatedBuilder(
              animation: pulseController,
              builder: (context, _) {
                final dotsCount = (pulseController.value * 3).floor() + 1;
                final dots = '.' * dotsCount;
                return TextWidget(
                  "${GamesUtdStrings.pleaseWaitGameLoading.tr().trim()}$dots",
                  style: AppText.body(context, color: AppRole.textSecondary),
                );
              },
            ),
          ],
        ),
      ),
    );
  }
}

/// Paints the rotating ring.
class _CircularArcPainter extends CustomPainter {
  @override
  void paint(Canvas canvas, Size size) {
    final Paint paint =
        Paint()
          ..strokeWidth = 6
          ..style = PaintingStyle.stroke
          ..shader = SweepGradient(
            colors: [
              AppRole.accent.withValues(alpha: 0.2),
              AppRole.accent,
              AppRole.accent.withValues(alpha: 0.2),
            ],
            stops: const [0.0, 0.5, 1.0],
          ).createShader(
            Rect.fromCircle(center: size.center(Offset.zero), radius: 70),
          );

    canvas.drawArc(
      Rect.fromCircle(center: size.center(Offset.zero), radius: 70),
      0,
      2 * math.pi,
      false,
      paint,
    );
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}
