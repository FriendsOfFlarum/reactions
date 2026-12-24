# Reactions by FriendsOfFlarum

![License](https://img.shields.io/badge/license-MIT-blue.svg) [![Latest Stable Version](https://img.shields.io/packagist/v/fof/reactions.svg)](https://packagist.org/packages/fof/reactions) [![OpenCollective](https://img.shields.io/badge/opencollective-fof-blue.svg)](https://opencollective.com/fof/donate) [![Donate](https://img.shields.io/badge/donate-datitisev-important.svg)](https://datitisev.me/donate)

A [Flarum](http://flarum.org) extension. A Flarum extension that adds reactions to your Flarum Community!

- Just click the react button when hovering over a post, and choose the reaction!
- Custom reactions can be easily added via the admin page
- Integration with `flarum/likes` and `fof/gamification`
- See who reacted to a post and when; the times can be turned off in the extension's settings
- Optional `flarum/audit` integration: logs changes to the reaction types and moderators removing reactions from posts
- Optional `flarum/messages` integration: members react to messages in their conversations, see who reacted, and are alerted when someone reacts to theirs. Grant it with the "React to messages" permission (Members have it to begin with). The table and permission are added when `flarum/messages` is enabled, whether before or after this extension.

### CDN

By default, this extension uses `Twemoji 14` delivered via `cdnjs.cloudflare.com`. You may however change this to any valid CDN of your chooosing, including switching out from Twemoji. See the extension settings in the Flarum admin panel for usage example.

![image](https://github.com/FriendsOfFlarum/reactions/assets/16573496/2b79e7d8-3e08-4e19-be54-0d5913500760)

### Installation

Install manually with composer:

```sh
composer require fof/reactions:"*"
```


### Updating

```sh
composer update fof/reactions
php flarum migrate
php flarum cache:clear
```

### Links

[![OpenCollective](https://img.shields.io/badge/donate-friendsofflarum-44AEE5?style=for-the-badge&logo=open-collective)](https://opencollective.com/fof/donate) [![GitHub](https://img.shields.io/badge/donate-datitisev-ea4aaa?style=for-the-badge&logo=github)](https://datitisev.me/donate/github)

- [Packagist](https://packagist.org/packages/fof/reactions)
- [GitHub](https://github.com/FriendsOfFlarum/reactions)
- [Discuss](https://discuss.flarum.org/d/20655)

An extension by [FriendsOfFlarum](https://github.com/FriendsOfFlarum).
