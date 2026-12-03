import 'package:general/src/features/ranking/ranking_strings.dart';
import 'package:general/src/features/ranking/ranking_assets.dart';
import 'package:carousel_slider/carousel_slider.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/presentation/bloc/top_users/fetch_top_ranking_bloc.dart';
import 'package:general/src/features/ranking/presentation/home_cards/rank_slider_widget.dart';

class SRRCarouselWidget extends StatefulWidget {
  const SRRCarouselWidget({super.key});

  @override
  State<SRRCarouselWidget> createState() => _SRRCarouselWidgetState();
}

class _SRRCarouselWidgetState extends State<SRRCarouselWidget> {
  // Cache carousel options - these don't change
  static final _carouselOptions = CarouselOptions(
    initialPage: 0,
    reverse: false,
    autoPlay: true,
    aspectRatio: 5,
    viewportFraction: 0.53,
    enlargeFactor: 0.2,
    enableInfiniteScroll: true,
    height: 100.h,
    autoPlayInterval: const Duration(seconds: 5),
    autoPlayAnimationDuration: const Duration(milliseconds: 600),
    autoPlayCurve: Curves.easeInOutCubic,
    enlargeCenterPage: true,
  );

  // Cache translated strings
  late final String _charmStarTitle;
  late final String _wealthStarTitle;
  late final String _gameStarTitle;

  @override
  void initState() {
    super.initState();
    _charmStarTitle = RankingStrings.charmStar.tr();
    _wealthStarTitle = RankingStrings.wealthStar.tr();
    _gameStarTitle = RankingStrings.gameStar.tr();
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<FetchTopUserImageBloc, FetchTopRankingState>(
      bloc: di<FetchTopUserImageBloc>(),
      buildWhen:
          (previous, current) =>
              previous.requestState != current.requestState ||
              previous.rankingEntity != current.rankingEntity,
      builder: (context, state) {
        if (state.requestState.isLoading) {
          return const AppLoading();
        }

        final ranking = state.rankingEntity;
        // Cache the topGamers image list to avoid repeated mapping
        final topGamerImages =
            ranking?.topGamers.map((e) => e.image).toList() ?? const [];

        return CarouselSlider(
          items: [
            RankSliderWidget(
              viewIndex: 2,
              data: ranking?.receiver ?? const [],
              background: RankingAssets.backgroundRankHomeCharm,
              title: _charmStarTitle,
            ),
            RankSliderWidget(
              viewIndex: 1,
              data: ranking?.sender ?? const [],
              background: RankingAssets.backgroundRankHomeWealth,
              title: _wealthStarTitle,
            ),
            RankSliderWidget(
              viewIndex: 3,
              data: topGamerImages,
              background: RankingAssets.backgroundRankHomeGame,
              title: _gameStarTitle,
            ),
          ],
          options: _carouselOptions,
        );
      },
    );
  }
}
