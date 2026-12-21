import app from 'flarum/forum/app';
import Notification from 'flarum/forum/components/Notification';
import Icon from 'flarum/common/components/Icon';
import { truncate } from 'flarum/common/utils/string';
import type { ModelIdentifier } from 'flarum/common/Model';
import type DialogMessage from 'ext:flarum/messages/common/models/DialogMessage';
import emoji from '../../common/util/emoji';

export default class MessageReactedNotification extends Notification {
  icon() {
    return 'fas fa-heart';
  }

  href() {
    const message = this.attrs.notification.subject() as DialogMessage;
    // Notifications include the message, not its conversation: only the conversation's ID.
    const dialogId = (message.data.relationships?.dialog?.data as ModelIdentifier | undefined)?.id;

    return dialogId ? app.route('dialog.message', { id: dialogId, near: message.number() }) : app.route('messages');
  }

  content() {
    const { identifier, type } = (this.attrs.notification.content() || {}) as { identifier?: string; type?: string };
    const reaction = type === 'emoji' ? <img src={emoji(identifier).url} loading="lazy" height="14px" /> : <Icon name={identifier!} />;

    return app.translator.trans('fof-reactions.forum.message_notification', {
      user: this.attrs.notification.fromUser(),
      reaction,
    });
  }

  excerpt() {
    return truncate((this.attrs.notification.subject() as DialogMessage).contentPlain() || '', 200);
  }
}
