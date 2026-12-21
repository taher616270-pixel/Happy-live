import 'dart:io';
import 'package:shimmer/shimmer.dart';
import 'package:general/src/core/cache/svg_cache_manager.dart';
import 'package:general/src/core/index.dart';

class CacheSvgWidget extends StatefulWidget {
  final String url;
  final double? width;
  final double? height;
  final double? widthLoading;
  final double? heightLoading;
  final double? widthError;
  final double? heightError;
  final double? radius;
  final BoxFit? boxFit;
  final BoxShape? shape;
  final Widget? child;
  final EdgeInsetsDirectional? padding;
  final EdgeInsetsDirectional? margin;
  final Border? border;
  final bool? skipLoadingPlaceholder;
  /// The image is the back of [child]: until it is ready the child sits on a pale box.
  final bool? wrapsChild;
  final bool? centerShimmer;
  final bool isStopLoadingAndError;
  final bool hideStates;
  final void Function()? detectError;

  /// Called once, after the frame that first drew the ready picture (not for a loading or failed state): a caller that keeps something under the
  /// picture takes it away then, since a picture with transparent parts shows what is under it.
  final VoidCallback? onLoaded;
  final bool? oneShot;
  final String? displayName;

  /// When true the empty/failed fallback keeps the BRAND APP LOGO. Defaults to
  /// FALSE so a photoless image NEVER shows the brand logo — the generic
  /// fallback is the neutral [PersonPlaceholder]. Set true ONLY at genuine
  /// brand-logo slots. [displayName] (initials) still takes precedence.
  final bool fallbackToLogo;

  const CacheSvgWidget({
    required this.url,
    super.key,
    this.height,
    this.width,
    this.padding,
    this.shape,
    this.boxFit,
    this.margin,
    this.border,
    this.child,
    this.radius,
    this.skipLoadingPlaceholder,
    this.widthError,
    this.heightError,
    this.wrapsChild = false,
    this.centerShimmer = false,
    this.heightLoading,
    this.widthLoading,
    this.detectError,
    this.onLoaded,
    this.isStopLoadingAndError = true,
    this.hideStates = false,
    this.oneShot = false,
    this.displayName,
    this.fallbackToLogo = false,
  });

  @override
  State<CacheSvgWidget> createState() => _CacheSvgWidgetState();
}

class _CacheSvgWidgetState extends State<CacheSvgWidget> {
  final _svgCacheManager = SvgCacheManager();
  final _isLoading = ValueNotifier<bool>(true);
  final _isError = ValueNotifier<bool>(false);

  String _cachedFilePath = '';
  Uint8List? _cachedBytes;

  @override
  void initState() {
    super.initState();
    if (kIsWeb) {
      _cachedFilePath = widget.url.trim().isEmpty
          ? ''
          : (widget.url.contains('https') ? widget.url : EndPoints.getImage(widget.url));
      _isError.value = _cachedFilePath.isEmpty;
      _isLoading.value = false;
      return;
    }
    // Synchronous disk-cache hit: an already-cached SVG paints on the first
    // frame with no shimmer flash and no async re-resolve. Only the cache MISS falls through to _loadSvg().
    if (_trySyncCacheHit()) {
      _isLoading.value = false;
      return;
    }
    _loadSvg();
  }

  /// Resolves the on-disk cache path for [widget.url] WITHOUT any await and,
  /// if the file already exists with content, records it. Returns true on a hit.
  bool _trySyncCacheHit() {
    if (kIsWeb) return false; // no on-disk cache in the browser
    final raw = widget.url.trim();
    if (raw.isEmpty || !raw.toLowerCase().endsWith('.svg')) return false;
    try {
      final url = raw.contains('https') ? raw : EndPoints.getImage(raw);
      final path =
          '${_svgCacheManager.getCachePath()}/${_svgCacheManager.extractRelativePath(url)}';
      final f = File(path);
      if (f.existsSync() && f.lengthSync() > 0) {
        _cachedFilePath = path;
        _cachedBytes = f.readAsBytesSync();
        return true;
      }
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, '_CacheSvgWidgetState._trySyncCacheHit'); }
    return false;
  }

  @override
  void didUpdateWidget(covariant CacheSvgWidget oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.url != oldWidget.url) _loadSvg();
  }

  Future<void> _loadSvg() async {
    if (kIsWeb) {
      _cachedFilePath = widget.url.trim().isEmpty
          ? ''
          : (widget.url.contains('https') ? widget.url : EndPoints.getImage(widget.url));
      _isError.value = _cachedFilePath.isEmpty;
      _isLoading.value = false;
      return;
    }
    _isLoading.value = true;
    _isError.value = false;

    final url = widget.url.contains('https')
        ? widget.url
        : EndPoints.getImage(widget.url);

    if (widget.url.isEmpty) {
      widget.detectError?.call();
      _isError.value = true;
      _isLoading.value = false;
      return;
    }

    if (kIsWeb) {
      // The browser cache is the HTTP cache: draw straight from the network.
      _cachedFilePath = url;
      _isError.value = false;
      _isLoading.value = false;
      return;
    }
    try {
      final file = await _svgCacheManager.getCachedSvg(url);
      if (file != null && await file.exists()) {
        _cachedFilePath = file.path;
        _cachedBytes = await file.readAsBytes();
        _isError.value = false;
      } else {
        widget.detectError?.call();
        _isError.value = true;
      }
    } catch (_) {
      widget.detectError?.call();
      _isError.value = true;
    } finally {
      _isLoading.value = false;
    }
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<bool>(
      valueListenable: _isLoading,
      builder: (_, isLoading, __) {
        if (widget.wrapsChild == true) {
          if (!_isError.value && _cachedFilePath.isNotEmpty) {
            return _buildSuccessWidget();
          }
          return _buildPlainBox();
        }

        if (isLoading && !(widget.skipLoadingPlaceholder ?? false)) {
          if (widget.isStopLoadingAndError == true && !widget.hideStates) {
            if (widget.centerShimmer == true) {
              return Center(child: _buildShimmer());
            } else {
              return _buildShimmer();
            }
          } else {
            return const SizedBox();
          }
        }

        return ValueListenableBuilder<bool>(
          valueListenable: _isError,
          builder: (_, isError, __) {
            if (!isError && _cachedFilePath.isNotEmpty) {
              return _buildSuccessWidget();
            }
            // hideStates hides the loading and error looks, never a loaded picture.
            if (widget.hideStates || (widget.oneShot ?? false)) {
              return const SizedBox.shrink();
            }
            return _buildErrorWidget();
          },
        );
      },
    );
  }


  String? _reportedPath;

  void _reportLoaded() {
    final report = widget.onLoaded;
    if (report == null || _reportedPath == _cachedFilePath) return;
    _reportedPath = _cachedFilePath;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) report();
    });
  }

  Widget _buildSuccessWidget() {
    _reportLoaded();
    return Container(
      height: widget.height,
      width: widget.width,
      margin: widget.margin,
      padding: widget.padding,
      decoration: BoxDecoration(
        shape: widget.shape ?? BoxShape.rectangle,
        border: widget.border,
        borderRadius: widget.shape == BoxShape.circle
            ? null
            : BorderRadius.circular(widget.radius ?? 0),
      ),
      child: Stack(
        fit: StackFit.expand,
        children: [
          kIsWeb
              ? SvgPicture.network(
                  _cachedFilePath,
                  fit: widget.boxFit ?? BoxFit.contain,
                  alignment: Alignment.center,
                  errorBuilder: (context, error, stackTrace) => const SizedBox.shrink(),
                )
              : SvgPicture.memory(
                  _cachedBytes ?? File(_cachedFilePath).readAsBytesSync(),
                  fit: widget.boxFit ?? BoxFit.contain,
                  alignment: Alignment.center,
                  errorBuilder: (context, error, stackTrace) => const SizedBox.shrink(),
                ),
          if (widget.child != null) widget.child!,
        ],
      ),
    );
  }

  Widget _buildErrorWidget() {
    // displayName != null marks an AVATAR context: fall back to the user's
    // initials (InitialsAvatar), never the app logo. Generic (non-avatar) SVGs
    // pass no displayName and keep the logo placeholder.
    if (widget.displayName != null) {
      final errorSize =
          widget.widthError ?? widget.width ?? widget.height ?? 60;
      return Container(
        height: widget.heightError ?? widget.height,
        width: widget.widthError ?? widget.width,
        margin: widget.margin,
        padding: widget.padding,
        decoration: BoxDecoration(
          border: widget.border,
          shape: widget.shape ?? BoxShape.rectangle,
          borderRadius: widget.shape == BoxShape.circle
              ? null
              : BorderRadius.circular(widget.radius ?? 0),
        ),
        clipBehavior: Clip.antiAlias,
        child: InitialsAvatar(
          name: widget.displayName!.trim(),
          size: errorSize,
          borderRadius: widget.shape == BoxShape.circle
              ? null
              : BorderRadius.circular(widget.radius ?? 0),
        ),
      );
    }
    // Genuine brand-logo slot: keep the app logo. Otherwise the generic
    // fallback is the neutral PersonPlaceholder — never the brand logo.
    if (!widget.fallbackToLogo) {
      return PersonPlaceholder(
        width: widget.widthError ?? widget.width,
        height: widget.heightError ?? widget.height,
        radius: widget.radius,
        shape: widget.shape,
        margin: widget.margin,
        padding: widget.padding,
        border: widget.border,
      );
    }
    return Container(
      height: widget.heightError ?? widget.height,
      width: widget.widthError ?? widget.width,
      margin: widget.margin,
      padding: widget.padding,
      decoration: BoxDecoration(
        border: widget.border,
        shape: widget.shape ?? BoxShape.rectangle,
        borderRadius: widget.shape == BoxShape.circle
            ? null
            : BorderRadius.circular(widget.radius ?? 0),
        image: DecorationImage(
          fit: widget.boxFit ?? BoxFit.contain,
          colorFilter: ColorFilter.mode(
            AppRole.textSecondary,
            BlendMode.srcIn,
          ),
          image: AssetImage(AssetsManager.logo),
        ),
      ),
      child: widget.child,
    );
  }

  Widget _buildPlainBox() {
    return Container(
      height: widget.height,
      width: widget.width,
      margin: widget.margin,
      padding: widget.padding,
      decoration: BoxDecoration(
        borderRadius: 8.radius,
        color: AppRole.border.withValues(alpha: 0.25),
      ),
      child: widget.child,
    );
  }

  Widget _buildShimmer() {
    return Shimmer.fromColors(
      baseColor: ColorManager.role.shimmerBase,
      highlightColor: ColorManager.role.shimmerHighlight,
      child: Container(
        height: widget.heightLoading ?? widget.height,
        width: widget.widthLoading ?? widget.width,
        decoration: BoxDecoration(
          shape: widget.shape ?? BoxShape.rectangle,
          color: ColorManager.role.shimmerBase,
          borderRadius: widget.shape == BoxShape.circle
              ? null
              : BorderRadius.circular(widget.radius ?? 0),
        ),
      ),
    );
  }
}
