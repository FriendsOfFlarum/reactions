import Extend from 'flarum/common/extenders';
import commonExtend from '../common/extend';
import Post from 'flarum/common/models/Post';
import PostReacttion from './models/PostReaction';
import Forum from 'flarum/common/models/Forum';
import Discussion from 'flarum/common/models/Discussion';
import PostReactedNotification from './components/PostReactedNotification';
import DialogMessage from 'ext:flarum/messages/common/models/DialogMessage';
import DialogMessageReaction from './messages/DialogMessageReaction';
import MessageReactedNotification from './messages/MessageReactedNotification';

export default [
  ...commonExtend,

  new Extend.Store() //
    .add('post_reactions', PostReacttion),

  new Extend.Model(Post) //
    .attribute('canReact')
    .attribute('canDeletePostReactions')
    .attribute('reactionCounts')
    .attribute('userReaction'),

  new Extend.Model(Forum) //
    .hasMany('reactions'),

  new Extend.Model(Discussion) //
    .attribute('canSeeReactions'),

  new Extend.Notification() //
    .add('postReacted', PostReactedNotification),

  // flarum/messages is an optional dependency, so it has loaded before this runs.
  ...('flarum-messages' in flarum.extensions
    ? [
        new Extend.Store() //
          .add('dialog-message-reactions', DialogMessageReaction),

        new Extend.Model(DialogMessage) //
          .attribute('canReact')
          .attribute('reactionCounts')
          .attribute('userReaction'),

        new Extend.Notification() //
          .add('messageReacted', MessageReactedNotification),
      ]
    : []),
];
