part of 'package:general/src/features/room/presentation/share/share_room_internal_screen.dart';

class _RoomFriendsSearchBar extends StatelessWidget {
  const _RoomFriendsSearchBar({
    required this.searchController,
  });
  final TextEditingController searchController;

  @override
  Widget build(BuildContext context) {
    return Container(
      color: ColorManager.white,
      child: Padding(
        padding: context.paddingOnly(start: 20, end: 8, bottom: 10),
        child: AppTextField.styled(
          RoomStrings.enterUserID.tr(),
          cursorColor: PinnedColors.textPrimary,
          hintStyle:
              context.bodyMedium.size(16).colorExt(ColorManager.greyTextColor),
          contentPadding: context.paddingSymmetric(horizontal: 10, vertical: 5),
          fillColor: ColorManager.greyTextColor.withValues(alpha: 0.1),
          border: OutlineInputBorder(
            borderSide: BorderSide.none,
            borderRadius: 10.radius,
          ),
          enabledBorder: OutlineInputBorder(
            borderSide: BorderSide.none,
            borderRadius: 10.radius,
          ),
          focusedBorder: OutlineInputBorder(
            borderSide: BorderSide.none,
            borderRadius: 10.radius,
          ),
          errorBorder: OutlineInputBorder(
            borderSide: BorderSide.none,
            borderRadius: 10.radius,
          ),
          focusedErrorBorder: OutlineInputBorder(
            borderSide: BorderSide.none,
            borderRadius: 10.radius,
          ),
          keyboardType: TextInputType.text,
          controller: searchController,
          suffixIcon: AppButton.plain(
              onTap: () {
                di<SearchBloc>().add(SearchEvent(
                    keyWord: normalizePublicIdQuery(searchController.text),
                    scope: 'user-friends',
                    loading: false,
                    page: '1'));
              },
              content: StringManager.search.tr(),
              fontSize: AppText.title(context).fontSize!,
              fontWeight: FontWeight.bold,
              fontColor: PinnedColors.gold),
        ),
      ),
    );
  }
}
