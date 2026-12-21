import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import Button from 'flarum/common/components/Button';
import type ItemList from 'flarum/common/utils/ItemList';
import type Mithril from 'mithril';
import type Message from 'ext:flarum/messages/forum/components/Message';
import type DialogMessage from 'ext:flarum/messages/common/models/DialogMessage';
import type MessageControls from 'ext:flarum/messages/forum/utils/MessageControls';
import PostReactAction from '../components/PostReactAction';
import PostReactionCounts from '../components/PostReactionCounts';
import reactToMessage, { isPending } from './reactToMessage';

const hasReactions = (message: DialogMessage): boolean => Object.values(message.reactionCounts() || {}).some((count) => count > 0);

const showReactions = (message: DialogMessage) => app.modal.show(() => import('./MessageReactionsModal'), { message });

export default function addMessageReactions() {
  // Message keeps its subtree until the message changes, which would hide the pending state.
  extend('ext:flarum/messages/forum/components/Message', 'oninit', function (this: Message) {
    this.subtree.check(() => isPending(this.attrs.message));
  });

  extend('ext:flarum/messages/forum/components/Message', 'actionItems', function (this: Message, items: ItemList<Mithril.Children>) {
    const message = this.attrs.message;

    if (!message.isComment() || message.isHidden()) return;

    items.add('react', <PostReactAction post={message} react={reactToMessage} allowUnreact />, 5);
  });

  extend('ext:flarum/messages/forum/components/Message', 'footerItems', function (this: Message, items: ItemList<Mithril.Children>) {
    const message = this.attrs.message;

    if (!message.isComment() || message.isHidden() || !hasReactions(message)) return;

    items.add('reactionCounts', <PostReactionCounts post={message} react={reactToMessage} showReactions={() => showReactions(message)} />, 10);
  });

  // MessageControls is a plain object in a lazily loaded chunk, so it is extended once that loads.
  flarum.reg.onLoad('flarum-messages', 'forum/utils/MessageControls', (controls: typeof MessageControls) => {
    extend(controls, 'userControls', function (items, message) {
      if (!message.isComment() || message.isHidden() || !hasReactions(message)) return;

      items.add(
        'viewReactions',
        <Button icon="fas fa-heart" onclick={() => showReactions(message)}>
          {app.translator.trans('fof-reactions.forum.mod_item')}
        </Button>
      );
    });
  });
}
