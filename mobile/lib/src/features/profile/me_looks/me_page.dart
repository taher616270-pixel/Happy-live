import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

/// Everything a UI variant is allowed to change about the "Me" profile tab.
///
/// A variant is a DESCRIPTION, not a page. The screen itself — the
/// [FetchUserDataBloc] subscription and its `buildWhen` projection, the
/// three-bloc pull-to-refresh, the [AppAsyncView] retry chrome, the
/// scroll view and the gaps between sections — is identical for every variant
/// and is written once, in [MePage]. Adding a bloc to the refresh,
/// or changing what a failed load offers, is therefore a single edit that every
/// variant picks up, and a new variant is a new [MePageSpec] with no new
/// page.
///
/// Only two things ever differed between the asri and zujaji profiles: the
/// scaffold colour and the ordered list of sections, so only those two are
/// described here.
@immutable
class MePageSpec {
  const MePageSpec({
    required this.buildSlices,
    this.scaffoldBackgroundColor,
    this.headerBleeds = false,
    this.paintsOwnPage = false,
  });

  /// The variant's sections, top to bottom, given the freshly fetched user.
  ///
  /// [context] is the [BlocBuilder]'s context, the one the pages this replaced
  /// pushed routes from. A builder rather than a stored list: it is called on
  /// every rebuild, so a section is free to read palette-backed colours
  /// (`ColorManager.primary` and friends are getters the admin panel repaints
  /// after startup) exactly as it did when the variant owned its own page.
  final List<Widget> Function(BuildContext context, MyDataEntity data)
      buildSlices;

  /// Passed straight to [Scaffold.backgroundColor]. `null` means "leave it to
  /// the ThemeData", which is what a page that omitted the argument did.
  final Color? scaffoldBackgroundColor;

  /// The first slice paints its own wash and runs under the status bar (it pads its own top by the inset), so the page leaves the top inset to it: with
  /// the page's SafeArea above it the status bar showed the shell's header colour as a band (owner, 2026-11-23: a red strip over the mico header).
  final bool headerBleeds;

  /// The page is a fixed colour of its own (a gift theme's palette): the panel's header band is not painted behind it and the scaffold is [scaffoldBackgroundColor] as it is.
  final bool paintsOwnPage;
}

/// The "Me" profile tab for every themed UI variant, arranged by [spec].
class MePage extends StatelessWidget {
  const MePage({super.key, required this.spec});

  final MePageSpec spec;

  /// Logical pixels between two neighbouring sections, and under the last one.
  /// Both variants already used these two values and nothing else.
  static const double _gapBetweenSlices = 16;
  static const double _gapAfterLastSlice = 30;

  @override
  Widget build(BuildContext context) {
    // The "Me" tab reads the top bar from the place every other page reads it.
    // It was the one screen in the themed shells with no band behind it at all,
    // so a buyer's `brand_header_bg` reached his home and stopped there (owner
    // report 2026-09-14).
    return spec.paintsOwnPage ? _page() : BackgroundImgWidget.headerBandIfChosen(_page(), mode: HeaderMode.main);
  }

  Widget _page() {
    return Scaffold(
      backgroundColor: spec.paintsOwnPage
          ? spec.scaffoldBackgroundColor
          : BackgroundImgWidget.pageFillUnderHeaderBand(
              spec.scaffoldBackgroundColor,
            ),
      body: SafeArea(
        top: !spec.headerBleeds,
        child: BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
          bloc: di<FetchUserDataBloc>(),
          buildWhen: (prev, curr) =>
              prev.reqState != curr.reqState ||
              prev.userEntity != curr.userEntity,
          builder: (context, state) {
            final slices = spec.buildSlices(
              context,
              state.userEntity ?? const MyDataEntity(),
            );
            return RefreshIndicatorWidget(
              onRefresh: () async {
                di<FetchUserDataBloc>().add(
                  const FetchMyDataEvent(isLoading: false),
                );
                await Places.call('wallet.balance', {'op': 'refresh'}).timeout(const Duration(seconds: 15), onTimeout: () => null);
              },
              child: AppAsyncView(
                reqState: state.reqState,
                title: '',
                subTitle: '',
                onTap: () => di<FetchUserDataBloc>()
                    .add(const FetchMyDataEvent(isLoading: false)),
                child: SingleChildScrollView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      for (var i = 0; i < slices.length; i++) ...[
                        slices[i],
                        (i == slices.length - 1
                                ? _gapAfterLastSlice
                                : _gapBetweenSlices)
                            .hBox,
                      ],
                    ],
                  ),
                ),
              ),
            );
          },
        ),
      ),
    );
  }
}
