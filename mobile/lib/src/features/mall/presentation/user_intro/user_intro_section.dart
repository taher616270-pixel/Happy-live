import 'package:general/src/features/animated_media/animated_kind.dart';
import 'package:general/src/features/mall/mall_strings.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/presentation/user_intro/bloc/get_user_intro_bloc.dart';
import 'package:general/src/features/mall/presentation/user_intro/bloc/get_user_intro_event.dart';
import 'package:general/src/features/mall/presentation/user_intro/bloc/get_user_intro_state.dart';

/// Id of the entrance effects block on the visitor profile's honor tab.
const String userIntroSectionId = 'user_intro';

final UserProfileSection userIntroProfileSection = UserProfileSection(
  id: userIntroSectionId,
  order: 10,
  feature: 'mall',
  placement: UserProfilePlacement.honor,
  builder: (_, userId) => UserIntroSection(userId: userId),
);

/// The entrance effects a user owns, as the visitor profile's honor tab shows them.
class UserIntroSection extends StatefulWidget {
  const UserIntroSection({super.key, required this.userId});

  final String userId;

  @override
  State<UserIntroSection> createState() => _UserIntroSectionState();
}

class _UserIntroSectionState extends State<UserIntroSection> {
  late final GetUserIntroBloc _bloc = di<GetUserIntroBloc>()
    ..add(GetUserIntro(id: widget.userId));

  @override
  void dispose() {
    _bloc.close();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          MallStrings.rideQuantity.tr(),
          style: AppText.title(context, color: ColorManager.textPrimary),
        ),
        AppSpace.sm.hBox,
        BlocBuilder<GetUserIntroBloc, GetUserIntroState>(
          bloc: _bloc,
          buildWhen: (prev, curr) =>
              prev.requestState != curr.requestState ||
              prev.userIntroModel != curr.userIntroModel,
          builder: (context, state) {
            final intros = state.userIntroModel ?? [];
            if (intros.isEmpty) {
              return GestureDetector(
                onTap: () => _bloc.add(GetUserIntro(id: widget.userId)),
                child: Padding(
                  padding: EdgeInsets.symmetric(vertical: AppSpace.md.h),
                  child: Center(
                    child: Text(
                      StringManager.noDataYet.tr(),
                      style: AppText.preview(context, color: ColorManager.secondaryText),
                    ),
                  ),
                ),
              );
            }
            return GridView.builder(
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                crossAxisCount: 2,
                crossAxisSpacing: 8.w,
                mainAxisSpacing: 8.h,
                childAspectRatio: 2.0,
              ),
              itemCount: intros.length,
              itemBuilder: (context, index) {
                final intro = intros[index];
                return Container(
                  decoration: ColorManager.cardDecoration(
                    borderRadius: BorderRadius.circular(AppRadius.sm.r),
                    boxShadow: [
                      BoxShadow(
                        color: AppRole.shadow(0.08),
                        blurRadius: 4,
                        offset: const Offset(0, 2),
                      ),
                    ],
                  ),
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      (intro.image).contains('.svga')
                          ? AnimatedAsset(
                              kind: AnimatedKind.svga,
                              request: AnimatedAssetRequest(
                                url: EndPoints.getImage(intro.image),
                                fit: BoxFit.contain,
                                height: 60.h,
                                width: double.infinity,
                              ))
                          : ImageViewWidget(
                              url: EndPoints.getImage(intro.image),
                              height: 60.h,
                              width: double.infinity,
                              boxFit: BoxFit.cover,
                            ),
                      if (intro.count > 0)
                        Text(MallStrings.countTimes.tr(namedArgs: {'count': '${intro.count}'}),
                            style: AppText.micro(context, color: AppRole.accentText)),
                    ],
                  ),
                );
              },
            );
          },
        ),
        AppSpace.xl.hBox,
      ],
    );
  }
}
