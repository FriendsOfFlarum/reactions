import Component, { type ComponentAttrs } from 'flarum/common/Component';
import humanTime from 'flarum/common/helpers/humanTime';
import type Mithril from 'mithril';
import type PostReaction from '../models/PostReaction';
import type DialogMessageReaction from '../messages/DialogMessageReaction';

export interface ReactionTimeAttrs extends ComponentAttrs {
  reaction?: PostReaction | DialogMessageReaction;
}

/** Empty when the forum hides reaction times, or the reaction predates them being recorded. */
export default class ReactionTime extends Component<ReactionTimeAttrs> {
  view(): Mithril.Children {
    const time = this.attrs.reaction?.reactedAt();

    return time ? <span className="ReactionsModal-time">{humanTime(time)}</span> : null;
  }
}
