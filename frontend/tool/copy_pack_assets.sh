#!/usr/bin/env bash
# أصول حزمتي الغرف والشات موجودة أصلًا في mobile/ بنفس البايتات.
# تُنسخ كما هي إلى frontend/assets قبل بناء الويب حتى تظهر الشاشات
# بنفس الشكل والأيقونات والخلفيات دون تغيير.
set -euo pipefail
cd "$(dirname "$0")/../.."

mkdir -p frontend/assets/voice_rooms/interactions frontend/assets/chat
cp -a mobile/lib/src/features/room/assets/icons frontend/assets/voice_rooms/icons
cp -a mobile/lib/src/features/room/assets/images frontend/assets/voice_rooms/images
cp -a mobile/lib/src/features/room/interactions/assets/icons frontend/assets/voice_rooms/interactions/icons
cp -a mobile/lib/src/features/room/interactions/assets/images frontend/assets/voice_rooms/interactions/images
cp -a mobile/lib/src/components/board_standing/assets/icons frontend/assets/voice_rooms/board_standing
cp -a mobile/lib/src/features/chats/assets/icons/chats.webp frontend/assets/chat/chats.webp
