#!/usr/bin/env bash
# أصول حزم الغرف والشات والبروفايل والمستويات موجودة أصلًا في mobile/
# بنفس البايتات. تُنسخ كما هي إلى frontend/assets قبل بناء الويب حتى
# تظهر الشاشات بنفس الشكل والأيقونات والخلفيات دون تغيير.
set -euo pipefail
cd "$(dirname "$0")/../.."

copy_dir() {
  mkdir -p "$2"
  cp -a "$1/." "$2/"
}

copy_dir mobile/lib/src/features/room/assets/icons frontend/assets/voice_rooms/icons
copy_dir mobile/lib/src/features/room/assets/images frontend/assets/voice_rooms/images
copy_dir mobile/lib/src/features/room/interactions/assets/icons frontend/assets/voice_rooms/interactions/icons
copy_dir mobile/lib/src/features/room/interactions/assets/images frontend/assets/voice_rooms/interactions/images
copy_dir mobile/lib/src/components/board_standing/assets/icons frontend/assets/voice_rooms/board_standing
mkdir -p frontend/assets/chat frontend/assets/levels
cp -a mobile/lib/src/features/chats/assets/icons/chats.webp frontend/assets/chat/chats.webp
copy_dir mobile/lib/src/features/profile/assets/icons frontend/assets/profile/icons
copy_dir mobile/lib/src/features/profile/assets/images frontend/assets/profile/images
copy_dir mobile/lib/src/features/profile/assets/me_looks frontend/assets/profile/me_looks
cp -a mobile/lib/src/features/levels/assets/icons/levels.webp frontend/assets/levels/levels.webp
