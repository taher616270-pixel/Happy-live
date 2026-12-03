import 'package:general/src/core/base/cache_clearers.dart';
import 'package:general/src/core/index.dart';

/// The one total of what every registered cache holds, shown next to "Clear cache".
class CacheSizeText extends StatelessWidget {
  const CacheSizeText({super.key});

  /// Bumped after the cache is cleared so the number is read again.
  static final ValueNotifier<int> cleared = ValueNotifier<int>(0);

  /// The size as a person reads it: the number kept left-to-right inside an Arabic sentence, the unit translated.
  static String format(int bytes) {
    final (number, unit) = bytes < 1024
        ? ('$bytes', StringManager.sizeUnitB)
        : bytes < 1024 * 1024
            ? ((bytes / 1024).toStringAsFixed(1), StringManager.sizeUnitKb)
            : bytes < 1024 * 1024 * 1024
                ? ((bytes / (1024 * 1024)).toStringAsFixed(1), StringManager.sizeUnitMb)
                : ((bytes / (1024 * 1024 * 1024)).toStringAsFixed(2), StringManager.sizeUnitGb);
    return '${isolateNumbers(number)} ${unit.tr()}';
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<int>(
      valueListenable: cleared,
      builder: (context, _, __) => FutureBuilder<int>(
        future: CacheClearers.totalSize(),
        builder: (context, snapshot) {
          final bytes = snapshot.data;
          if (bytes == null) return const SizedBox.shrink();
          return Padding(
            padding: EdgeInsetsDirectional.only(end: AppSpace.sm.w),
            child: Text(
              format(bytes),
              style: context.bodyMedium.size(13).colorExt(AppRole.textSecondary),
            ),
          );
        },
      ),
    );
  }
}
