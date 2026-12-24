import app from 'flarum/forum/app';
import Modal, { type IInternalModalAttrs } from 'flarum/common/components/Modal';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import Avatar from 'flarum/common/components/Avatar';
import Button from 'flarum/common/components/Button';
import Link from 'flarum/common/components/Link';
import username from 'flarum/common/helpers/username';
import PaginatedListState from 'flarum/common/states/PaginatedListState';
import type Mithril from 'mithril';
import type User from 'flarum/common/models/User';
import type DialogMessage from 'ext:flarum/messages/common/models/DialogMessage';
import ReactionComponent from '../../common/components/ReactionComponent';
import ReactionTime from '../components/ReactionTime';
import type Reaction from '../../common/models/Reaction';
import type DialogMessageReaction from './DialogMessageReaction';
import groupBy from '../utils/groupBy';

export interface MessageReactionsModalAttrs extends IInternalModalAttrs {
  message: DialogMessage;
}

class MessageReactionsState extends PaginatedListState<DialogMessageReaction> {
  constructor(message: DialogMessage) {
    super({ filter: { message: message.id()! } }, 1, 20);
  }

  get type(): string {
    return 'dialog-message-reactions';
  }

  protected requestParams() {
    return { include: 'user,reaction', filter: this.params.filter };
  }
}

export default class MessageReactionsModal extends Modal<MessageReactionsModalAttrs, MessageReactionsState> {
  state!: MessageReactionsState;

  className() {
    return 'ReactionsModal Modal--small';
  }

  title() {
    return app.translator.trans('fof-reactions.forum.modal.title');
  }

  oninit(vnode: Mithril.Vnode<MessageReactionsModalAttrs, this>) {
    super.oninit(vnode);

    this.state = new MessageReactionsState(this.attrs.message);
    this.state.refresh();
  }

  content(): Mithril.Children {
    if (this.state.isInitialLoading()) {
      return (
        <div className="Modal-body">
          <LoadingIndicator />
        </div>
      );
    }

    const rows = this.state.getPages().flatMap((page) => page.items);
    const grouped = groupBy(rows, (row: DialogMessageReaction) => row.reactionId());
    const counts = this.attrs.message.reactionCounts() || {};

    const sections = Object.keys(grouped)
      .map((reactionId) => [app.store.getById<Reaction>('reactions', reactionId), grouped[reactionId]] as const)
      .filter(([reaction]) => reaction);

    if (!sections.length) {
      return (
        <div className="Modal-body ReactionsModal-empty">
          <p>{app.translator.trans('fof-reactions.forum.modal.no_reactions')}</p>
        </div>
      );
    }

    return (
      <>
        <div className="Modal-body">
          {sections.map(([reaction, reactions]) => (
            <div className="ReactionsModal-group" key={reaction!.id()}>
              <div className="ReactionsModal-groupHeader">
                <ReactionComponent reaction={reaction} className="ReactionsModal-reactionIcon" />
                <span className="ReactionsModal-reactionName">{reaction!.display() || reaction!.identifier()}</span>
                <span className="ReactionsModal-reactionCount">{counts[reaction!.id()!] ?? reactions.length}</span>
              </div>
              <ul className="ReactionsModal-users">
                {reactions.map((row) => {
                  const user = row.user() as User | false | undefined;

                  return user ? (
                    <li key={row.id()} className="ReactionsModal-user">
                      <Link href={app.route.user(user)}>
                        <Avatar user={user} loading="lazy" />
                        <span className="ReactionsModal-username">{username(user)}</span>
                      </Link>
                      <ReactionTime reaction={row} />
                    </li>
                  ) : null;
                })}
              </ul>
            </div>
          ))}
        </div>
        {this.state.hasNext() && (
          <div className="Modal-footer">
            <Button className="Button Button--block" onclick={() => this.state.loadNext()} loading={this.state.isLoadingNext()}>
              {app.translator.trans('fof-reactions.forum.modal.load_more')}
            </Button>
          </div>
        )}
      </>
    );
  }
}
