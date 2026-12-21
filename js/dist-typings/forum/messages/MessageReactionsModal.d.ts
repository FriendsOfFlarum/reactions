import Modal, { type IInternalModalAttrs } from 'flarum/common/components/Modal';
import PaginatedListState from 'flarum/common/states/PaginatedListState';
import type Mithril from 'mithril';
import type DialogMessage from 'ext:flarum/messages/common/models/DialogMessage';
import type DialogMessageReaction from './DialogMessageReaction';
export interface MessageReactionsModalAttrs extends IInternalModalAttrs {
    message: DialogMessage;
}
declare class MessageReactionsState extends PaginatedListState<DialogMessageReaction> {
    constructor(message: DialogMessage);
    get type(): string;
    protected requestParams(): {
        include: string;
        filter: any;
    };
}
export default class MessageReactionsModal extends Modal<MessageReactionsModalAttrs, MessageReactionsState> {
    state: MessageReactionsState;
    className(): string;
    title(): string | any[];
    oninit(vnode: Mithril.Vnode<MessageReactionsModalAttrs, this>): void;
    content(): Mithril.Children;
}
export {};
