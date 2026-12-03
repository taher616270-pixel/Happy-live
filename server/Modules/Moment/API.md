# Moments API

Every route is under `api/`, behind `auth:sanctum`, the app switch `moments` (the setting `moment_status`), the ban guard and the last-seen update. The write routes of a post, a comment and a like are also behind the ban restriction `moments`. The answer is the base envelope `{success, message, data}`. Test: `Tests/Feature/MomentApiInventoryTest.php` (a request for each row, and a check that this list and the routes are the same).

| Route | What it does | Parameters | Answer and refusals |
|---|---|---|---|
| `GET api/moment` | One page (10) of the feed | `type`: 1 a user's moments (`user_id`, mine when missing), 2 the ones I liked; 3, 4, 5 and 6 (the old tabs) answer an empty page; `page` | `data` is the moments with `user`, `images`, `like_num`, `comment_num`, `gifts_count`, `is_like`, `liked_by_me`, `views_count`, `is_following_author`, `first_comment` (`user_name`, `text`, or null), `width` and `height` of the first picture; an unknown `type` answers the message `Please select a valid type` |
| `POST api/moment` | Publishes a moment | `contacts` (the text), `multi_image[]` (pictures, stored by a queued job) | `success` true; an empty post is 422 |
| `DELETE api/moment/{moment}` | The author removes the moment | | 200; 403 for anybody else; 404 when it is not there |
| `GET api/moments/feed` | The one feed, ranked by points and age (see CHANGELOG 1.4.0): a request without a cursor draws a new session (moments shown within a day come last), the cursor goes on from it with no moment twice | `cursor` (the `next_cursor` of the page before) | `data` is the moments as in `GET api/moment`; `paginates` is `next_cursor` and `has_more` |
| `GET api/moments/search` | The moments whose text, first comment or author name holds `q` | `q`, `page` | `data` is the moments; `paginates.meta.total` is the number of results |
| `POST api/moment/{id}/share` | Counts a share once for each user, never the author's own (3 points); 404 for a moment that is gone or an author in a block with the user; 30 a minute | | `success` true |
| `POST api/moment/{id}/view` | Counts a view once for each user, never the author's own | | `success` true |
| `GET api/moment/{moment_id}/comment` | One page (10) of the comments, newest first | `page` | `data` is the comments with their author; 402 when the moment is not there |
| `POST api/moment/{moment_id}/comment` | Adds a comment (the author is notified) | `comment` | `success` true; 402 when the moment is not there |
| `DELETE api/moment/{moment_id}/comment/{comment}` | The comment's author or the moment's author removes it | | 200; 403 for anybody else; 404 when the comment is not under this moment; 402 when the moment is not there |
| `GET api/moment/{moment_id}/like` | One page (10) of the likes | `page` | `data` is the likes with their user; 402 when the moment is not there |
| `POST api/moment/{moment_id}/like` | Likes, or takes the like back on a second call (the author is notified of a new like) | | `success` true; 402 when the moment is not there |
| `POST api/moment/{moment_id}/gift` | A gift on the moment, paid by the gifts feature | `gift_id`, `num`, `type` | 404 when the gifts feature is not there, the gift is not there, or it is a lucky gift; 407 on a missing balance; 422 for a missing `gift_id` or `num`, a number under 1 one above 9,000,000,000,000,000, or a total price above 9,000,000,000,000,000; nothing is written on a refusal |
| `GET api/moments/users/{id}/gifts` | The gifts of a moment, summed for each sender (`id` is the moment) | | `data` is the senders with `total_num_gift` |
| `POST api/moment/{moment_id}/report` | Reports a moment | `description`, `type` (255 characters each at most) | `success` true; refused for the moment's own author (422), a second report by the same user (402), a missing text or type (422), a long text (422) or a moment that is not there (402) |
