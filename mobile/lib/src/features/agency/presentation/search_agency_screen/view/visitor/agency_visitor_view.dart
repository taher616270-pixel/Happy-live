import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/features/agency/domain/entity/information_agency_entity.dart';

/// What the visitor's agency page shows (owner 11-27 design, "very good"): read from the real answer of the server, never a sample.
class AgencyVisitorData {
  const AgencyVisitorData({
    required this.name,
    required this.image,
    required this.id,
    required this.agencyType,
    required this.membersCount,
    required this.ownerId,
    required this.ownerName,
    required this.ownerImage,
    required this.ownerUid,
    this.country,
    this.bio = '',
    this.admins = const [],
    this.stars = const [],
  });

  final String name;
  final String image;
  final String id;

  /// The server's `agency_type`: `hosts ` (with a trailing space) or `shipping`; anything else draws no chip.
  final String agencyType;
  final int membersCount;
  final TheCountryEntity? country;
  final String bio;
  final int ownerId;
  final String ownerName;
  final String ownerImage;
  final String ownerUid;
  final List<StarEntity> admins;
  final List<StarEntity> stars;
}

/// The visitor's agency page body: the cream header gradient, the logo and name, the figures, the bio, the management, the stars. No frame
/// pictures and no animation: the three places are drawn with rings. Every colour is a role of the theme.
class AgencyVisitorView extends StatelessWidget {
  const AgencyVisitorView({
    super.key,
    required this.data,
    required this.onOwnerTap,
    required this.onAdminsTap,
    required this.onStarsTap,
    this.bottomSpace = 96,
  });

  final AgencyVisitorData data;
  final VoidCallback onOwnerTap;
  final VoidCallback onAdminsTap;
  final VoidCallback onStarsTap;

  /// Room under the last row so the pinned join bar never covers it.
  final double bottomSpace;

  static const double _gradientHeight = 420;

  @override
  Widget build(BuildContext context) {
    final stars = data.stars;
    return Stack(
      children: [
        PositionedDirectional(
          top: 0,
          start: 0,
          end: 0,
          height: _gradientHeight.h,
          child: DecoratedBox(
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                colors: [AppRole.accentSoft, AppRole.accentSoft.withValues(alpha: 0)],
              ),
            ),
          ),
        ),
        ListView(
          padding: EdgeInsets.fromLTRB(16.w, 8.h, 16.w, bottomSpace.h),
          children: [
            _Identity(data: data),
            14.hBox,
            _Figures(data: data),
            if (data.bio.trim().isNotEmpty) ...[
              12.hBox,
              _Card(
                title: AgencyStrings.aboutAgency,
                child: Text(
                  data.bio.trim(),
                  style: context.bodyMedium.w400.size(13).colorExt(AppRole.textSecondary),
                ),
              ),
            ],
            12.hBox,
            _Management(data: data, onOwnerTap: onOwnerTap, onAdminsTap: onAdminsTap),
            if (stars.isNotEmpty) ...[
              12.hBox,
              _Stars(stars: stars, onViewAll: onStarsTap),
            ],
          ],
        ),
      ],
    );
  }
}

class _Card extends StatelessWidget {
  const _Card({required this.child, this.title, this.trailing, this.padding});

  final Widget child;
  final String? title;
  final Widget? trailing;
  final EdgeInsetsGeometry? padding;

  @override
  Widget build(BuildContext context) {
    return DecoratedBox(
      decoration: BoxDecoration(
        color: AppRole.surface,
        borderRadius: BorderRadius.circular(18.r),
        border: Border.all(color: AppRole.border),
      ),
      child: Padding(
        padding: padding ?? EdgeInsets.all(14.w),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (title != null)
              Padding(
                padding: EdgeInsets.only(bottom: 10.h),
                child: Row(
                  children: [
                    Expanded(
                      child: Text(title!.tr(), style: context.bodyMedium.w700.size(15).colorExt(AppRole.accentText)),
                    ),
                    if (trailing != null) trailing!,
                  ],
                ),
              ),
            child,
          ],
        ),
      ),
    );
  }
}

class _Identity extends StatelessWidget {
  const _Identity({required this.data});

  final AgencyVisitorData data;

  @override
  Widget build(BuildContext context) {
    final type = data.agencyType.trim();
    final typeLabel = type == 'hosts'
        ? AgencyStrings.hostsAgencyType
        : type == 'shipping'
            ? AgencyStrings.shippingAgencyType
            : null;
    return Column(
      children: [
        _Logo(image: data.image, name: data.name),
        10.hBox,
        Text(
          data.name,
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          textAlign: TextAlign.center,
          style: context.bodyMedium.w700.size(19).colorExt(AppRole.textPrimary),
        ),
        8.hBox,
        Wrap(
          alignment: WrapAlignment.center,
          crossAxisAlignment: WrapCrossAlignment.center,
          spacing: 8.w,
          children: [
            DecoratedBox(
              decoration: BoxDecoration(
                color: AppRole.surface,
                borderRadius: BorderRadius.circular(20.r),
                border: Border.all(color: AppRole.border),
              ),
              child: Padding(
                padding: EdgeInsets.symmetric(horizontal: 10.w, vertical: 2.h),
                child: _IdLine(
                  value: data.id,
                  textStyle: context.bodyMedium.w600.size(12),
                  mainAxisAlignment: MainAxisAlignment.center,
                ),
              ),
            ),
            if (typeLabel != null)
              DecoratedBox(
                decoration: BoxDecoration(color: AppRole.accent, borderRadius: BorderRadius.circular(20.r)),
                child: Padding(
                  padding: EdgeInsets.symmetric(horizontal: 12.w, vertical: 5.h),
                  child: Text(typeLabel.tr(), style: context.bodyMedium.w600.size(12).colorExt(AppRole.onAccent)),
                ),
              ),
          ],
        ),
      ],
    );
  }
}

class _Logo extends StatelessWidget {
  const _Logo({required this.image, required this.name});

  final String image;
  final String name;

  @override
  Widget build(BuildContext context) {
    final size = 84.w;
    final letter = name.trim().isEmpty ? '' : String.fromCharCodes(name.trim().runes.take(1)).toUpperCase();
    return Container(
      width: size,
      height: size,
      padding: EdgeInsets.all(1.5.w),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(26.r),
        border: Border.all(color: AppRole.gold, width: 1.5.w),
      ),
      child: Container(
        padding: EdgeInsets.all(3.w),
        decoration: BoxDecoration(color: AppRole.surface, borderRadius: BorderRadius.circular(24.r)),
        child: ClipRRect(
          borderRadius: BorderRadius.circular(20.r),
          child: image.trim().isEmpty
              ? DecoratedBox(
                  decoration: BoxDecoration(
                    gradient: LinearGradient(
                      begin: Alignment.topLeft,
                      end: Alignment.bottomRight,
                      colors: [AppRole.gold, AppRole.accent, AppRole.goldDeep],
                    ),
                  ),
                  child: Center(
                    child: Text(letter, style: context.bodyMedium.w700.size(38).colorExt(AppRole.onAccent)),
                  ),
                )
              : EntityImage(image: image, name: name, size: size - 9.w),
        ),
      ),
    );
  }
}

class _Figures extends StatelessWidget {
  const _Figures({required this.data});

  final AgencyVisitorData data;

  @override
  Widget build(BuildContext context) {
    final country = data.country;
    final hasCountry = country != null && (country.name ?? '').trim().isNotEmpty;
    final cells = <Widget>[
      _Figure(label: AgencyStrings.agencyMembersLabel, value: Text('${data.membersCount}', style: _valueStyle(context))),
      _Figure(label: AgencyStrings.agencyManagersLabel, value: Text('${data.admins.length}', style: _valueStyle(context))),
      if (hasCountry)
        _Figure(
          label: AgencyStrings.agencyCountryLabel,
          value: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              if ((country.flag ?? '').trim().isNotEmpty) ...[
                ImageViewWidget(url: country.flag!, width: 26.w, height: 18.h, radius: 3.r, boxFit: BoxFit.cover),
                6.wBox,
              ],
              Flexible(
                child: Text(country.name!, maxLines: 1, overflow: TextOverflow.ellipsis, style: _valueStyle(context)),
              ),
            ],
          ),
        ),
    ];
    return _Card(
      padding: EdgeInsets.symmetric(horizontal: 6.w, vertical: 12.h),
      child: IntrinsicHeight(
        child: Row(
          children: [
            for (var i = 0; i < cells.length; i++) ...[
              if (i > 0) VerticalDivider(width: 1, thickness: 1, color: AppRole.border),
              Expanded(child: cells[i]),
            ],
          ],
        ),
      ),
    );
  }

  TextStyle _valueStyle(BuildContext context) => context.bodyMedium.w700.size(18).colorExt(AppRole.textPrimary);
}

class _Figure extends StatelessWidget {
  const _Figure({required this.label, required this.value});

  final String label;
  final Widget value;

  @override
  Widget build(BuildContext context) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        value,
        4.hBox,
        Text(label.tr(), style: context.bodyMedium.w400.size(12).colorExt(AppRole.textSecondary)),
      ],
    );
  }
}

class _Management extends StatelessWidget {
  const _Management({required this.data, required this.onOwnerTap, required this.onAdminsTap});

  final AgencyVisitorData data;
  final VoidCallback onOwnerTap;
  final VoidCallback onAdminsTap;

  @override
  Widget build(BuildContext context) {
    final admins = data.admins;
    final shown = admins.take(3).toList();
    final more = admins.length - shown.length;
    return _Card(
      title: AgencyStrings.agencyManagement,
      child: Column(
        children: [
          InkWell(
            onTap: onOwnerTap,
            child: Row(
              children: [
                UserImage(shape: AvatarShape.person, image: data.ownerImage, displayName: data.ownerName, imageSize: 44.w),
                10.wBox,
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Flexible(
                            child: Text(
                              data.ownerName,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: context.bodyMedium.w700.size(14).colorExt(AppRole.textPrimary),
                            ),
                          ),
                          6.wBox,
                          DecoratedBox(
                            decoration: BoxDecoration(color: AppRole.accentSoft, borderRadius: BorderRadius.circular(10.r)),
                            child: Padding(
                              padding: EdgeInsets.symmetric(horizontal: 8.w, vertical: 2.h),
                              child: Text(
                                AgencyStrings.agencyOwner.tr(),
                                style: context.bodyMedium.w600.size(10).colorExt(AppRole.accentText),
                              ),
                            ),
                          ),
                        ],
                      ),
                      _IdLine(
                        value: data.ownerUid,
                        copyable: false,
                        textStyle: context.bodyMedium.w400.size(11),
                        mainAxisAlignment: MainAxisAlignment.start,
                      ),
                    ],
                  ),
                ),
                Icon(Icons.chevron_right_rounded, color: AppRole.textSecondary).directionalFlip(context),
              ],
            ),
          ),
          if (admins.isNotEmpty) ...[
            Padding(padding: EdgeInsets.symmetric(vertical: 10.h), child: Divider(height: 1, color: AppRole.border)),
            InkWell(
              onTap: onAdminsTap,
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      AgencyStrings.agencyAdmins.tr(),
                      style: context.bodyMedium.w600.size(14).colorExt(AppRole.textPrimary),
                    ),
                  ),
                  SizedBox(
                    height: 30.w,
                    width: 30.w + (shown.length - 1) * 20.w + (more > 0 ? 34.w : 0),
                    child: Stack(
                      children: [
                        for (var i = 0; i < shown.length; i++)
                          PositionedDirectional(
                            start: i * 20.w,
                            child: DecoratedBox(
                              decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: AppRole.surface, width: 2.w)),
                              child: UserImage(
                                shape: AvatarShape.person,
                                image: shown[i].image ?? '',
                                displayName: shown[i].name ?? '',
                                imageSize: 30.w,
                              ),
                            ),
                          ),
                        if (more > 0)
                          PositionedDirectional(
                            start: shown.length * 20.w + 4.w,
                            top: 0,
                            bottom: 0,
                            child: Center(
                              child: DecoratedBox(
                                decoration: BoxDecoration(color: AppRole.accentSoft, borderRadius: BorderRadius.circular(15.r)),
                                child: Padding(
                                  padding: EdgeInsets.symmetric(horizontal: 8.w, vertical: 4.h),
                                  child: Text('+$more', style: context.bodyMedium.w700.size(11).colorExt(AppRole.accentText)),
                                ),
                              ),
                            ),
                          ),
                      ],
                    ),
                  ),
                  8.wBox,
                  Icon(Icons.chevron_right_rounded, color: AppRole.textSecondary).directionalFlip(context),
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }
}

extension on Icon {
  /// The chevron points the way the page reads: toward the end of the line.
  Widget directionalFlip(BuildContext context) => Directionality.of(context) == TextDirection.rtl
      ? Transform.flip(flipX: true, child: this)
      : this;
}

/// The ring colour of a place: gold, silver, bronze. Roles of the theme, never a fixed colour.
Color _placeColor(int place) => switch (place) {
      1 => AppRole.gold,
      2 => Color.alphaBlend(AppRole.textSecondary.withValues(alpha: 0.5), AppRole.surface),
      _ => AppRole.orangeDeep,
    };

class _Stars extends StatelessWidget {
  const _Stars({required this.stars, required this.onViewAll});

  final List<StarEntity> stars;
  final VoidCallback onViewAll;

  @override
  Widget build(BuildContext context) {
    final rest = stars.length > 3 ? stars.skip(3).toList() : <StarEntity>[];
    return _Card(
      title: AgencyStrings.agencyStars,
      trailing: stars.length > 3
          ? InkWell(
              onTap: onViewAll,
              child: Text(AgencyStrings.viewAllStars.tr(), style: context.bodyMedium.w600.size(12).colorExt(AppRole.accentText)),
            )
          : null,
      child: Column(
        children: [
          // the podium reads the same in both directions: second, first, third from the left
          Directionality(
            textDirection: TextDirection.ltr,
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(child: Padding(padding: EdgeInsets.only(top: 22.h), child: _Place(place: 2, star: stars.length > 1 ? stars[1] : null))),
                Expanded(child: _Place(place: 1, star: stars[0])),
                Expanded(child: Padding(padding: EdgeInsets.only(top: 22.h), child: _Place(place: 3, star: stars.length > 2 ? stars[2] : null))),
              ],
            ),
          ),
          for (var i = 0; i < rest.length; i++) ...[
            Padding(padding: EdgeInsets.symmetric(vertical: 8.h), child: Divider(height: 1, color: AppRole.border)),
            _Row(place: i + 4, star: rest[i]),
          ],
        ],
      ),
    );
  }
}

class _Place extends StatelessWidget {
  const _Place({required this.place, required this.star});

  final int place;
  final StarEntity? star;

  @override
  Widget build(BuildContext context) {
    final first = place == 1;
    final size = (first ? 72 : 58).w;
    final ring = _placeColor(place);
    final star = this.star;
    return Column(
      children: [
        SizedBox(
          height: size + 3.w * 2 + 11.h,
          width: size + 3.w * 2,
          child: Stack(
            clipBehavior: Clip.none,
            alignment: Alignment.topCenter,
            children: [
              if (first && star != null)
                Positioned(top: -12.h, child: SizedBox(width: 26.w, height: 14.h, child: CustomPaint(painter: _CrownPainter(AppRole.gold)))),
              Positioned(
                top: 2.h,
                child: star == null
                    ? _EmptySlot(size: size + 3.w * 2, color: ring)
                    : Container(
                        padding: EdgeInsets.all(3.w),
                        decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: ring, width: 3.w)),
                        child: UserImage(
                          shape: AvatarShape.person,
                          image: star.image ?? '',
                          displayName: star.name ?? '',
                          imageSize: size,
                        ),
                      ),
              ),
              PositionedDirectional(
                bottom: 0,
                child: Container(
                  width: 22.w,
                  height: 22.w,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    color: star == null ? AppRole.surface : ring,
                    border: Border.all(color: AppRole.surface, width: 2.w),
                  ),
                  child: Text(
                    '$place',
                    style: context.bodyMedium.w700.size(11).colorExt(star == null ? AppRole.textSecondary : AppRole.surface),
                  ),
                ),
              ),
            ],
          ),
        ),
        6.hBox,
        if (star == null)
          Text(AgencyStrings.waitingForStar.tr(), textAlign: TextAlign.center, style: context.bodyMedium.w400.size(11).colorExt(AppRole.textSecondary))
        else ...[
          Text(
            star.name ?? '',
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            textAlign: TextAlign.center,
            style: context.bodyMedium.w700.size(13).colorExt(AppRole.textPrimary),
          ),
          _IdLine(
            value: star.uid ?? '',
            copyable: false,
            textStyle: context.bodyMedium.w400.size(10),
            mainAxisAlignment: MainAxisAlignment.center,
          ),
        ],
      ],
    );
  }
}

class _EmptySlot extends StatelessWidget {
  const _EmptySlot({required this.size, required this.color});

  final double size;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: size,
      height: size,
      child: CustomPaint(painter: _DashedCirclePainter(color.withValues(alpha: 0.55))),
    );
  }
}

class _Row extends StatelessWidget {
  const _Row({required this.place, required this.star});

  final int place;
  final StarEntity star;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        SizedBox(
          width: 22.w,
          child: Text('$place', style: context.bodyMedium.w700.size(14).colorExt(AppRole.accentText)),
        ),
        UserImage(shape: AvatarShape.person, image: star.image ?? '', displayName: star.name ?? '', imageSize: 44.w),
        10.wBox,
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                star.name ?? '',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: context.bodyMedium.w700.size(14).colorExt(AppRole.textPrimary),
              ),
              _IdLine(
                value: star.uid ?? '',
                copyable: false,
                textStyle: context.bodyMedium.w400.size(11),
                mainAxisAlignment: MainAxisAlignment.start,
              ),
            ],
          ),
        ),
      ],
    );
  }
}

class _CrownPainter extends CustomPainter {
  const _CrownPainter(this.color);

  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final w = size.width;
    final h = size.height;
    final path = Path()
      ..moveTo(0, h)
      ..lineTo(0, h * 0.25)
      ..lineTo(w * 0.25, h * 0.6)
      ..lineTo(w * 0.5, 0)
      ..lineTo(w * 0.75, h * 0.6)
      ..lineTo(w, h * 0.25)
      ..lineTo(w, h)
      ..close();
    canvas.drawPath(path, Paint()..color = color);
  }

  @override
  bool shouldRepaint(_CrownPainter old) => old.color != color;
}

class _DashedCirclePainter extends CustomPainter {
  const _DashedCirclePainter(this.color);

  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeWidth = 2;
    final rect = Offset.zero & size;
    const dashes = 24;
    const sweep = 2 * 3.141592653589793 / dashes;
    for (var i = 0; i < dashes; i++) {
      canvas.drawArc(rect.deflate(1), i * sweep, sweep * 0.55, false, paint);
    }
  }

  @override
  bool shouldRepaint(_DashedCirclePainter old) => old.color != color;
}

/// The one place this page draws an ID (an agency's, an owner's, a star's): the kit's ID line, copy icon included when it may be copied.
class _IdLine extends StatelessWidget {
  const _IdLine({required this.value, this.textStyle, this.mainAxisAlignment, this.copyable = true});

  final String value;
  final TextStyle? textStyle;
  final MainAxisAlignment? mainAxisAlignment;
  final bool copyable;

  @override
  Widget build(BuildContext context) =>
      PublicIdView(value: value, textStyle: textStyle, mainAxisAlignment: mainAxisAlignment, copyable: copyable);
}
