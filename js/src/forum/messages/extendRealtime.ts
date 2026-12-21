import app from 'flarum/forum/app';
import RealtimeExtend from 'ext:flarum/realtime/forum/extenders/Realtime';

const EVENTS = ['FoF\\Reactions\\Messages\\Event\\DialogMessageWasReacted', 'FoF\\Reactions\\Messages\\Event\\DialogMessageWasUnreacted'];

/** Only a message this browser already has is updated: an unloaded one is fetched with its conversation. */
export default function extendRealtime() {
  const realtime = new RealtimeExtend();

  EVENTS.forEach((event) =>
    realtime.onUserChannelEvent(event, (data: any) => {
      const id: string | undefined = data?.data?.id;

      if (!id || !app.store.getById('dialog-messages', id)) return;

      app.store.pushPayload(data);
      m.redraw();
    })
  );

  realtime.extend(app, { name: 'fof-reactions-messages', exports: {} });
}
