import app from 'flarum/forum/app';
import haptic from 'flarum/common/utils/haptic';
import type DialogMessage from 'ext:flarum/messages/common/models/DialogMessage';
import type Reaction from '../../common/models/Reaction';

/** Messages with a change on its way: clicks meanwhile are ignored, so responses can't arrive out of order. */
const pending = new WeakSet<DialogMessage>();

export const isPending = (message: DialogMessage): boolean => pending.has(message);

export default function reactToMessage(message: DialogMessage, reaction: Reaction | null, loading: Record<string, boolean>): Promise<void> {
  if (pending.has(message)) return Promise.resolve();

  const id = reaction ? reaction.id()! : 'null';

  if (reaction) haptic('success');

  pending.add(message);
  loading[id] = true;
  m.redraw();

  return app
    .request({
      method: reaction ? 'POST' : 'DELETE',
      url: `${app.forum.attribute('apiUrl')}/dialog-messages/${message.id()}/reactions${reaction ? '/' + reaction.id() : ''}`,
    })
    .then(
      (payload: any) => {
        app.store.pushPayload(payload);
      },
      // Core has already shown the error.
      () => {}
    )
    .finally(() => {
      pending.delete(message);
      delete loading[id];
      m.redraw();
    });
}
