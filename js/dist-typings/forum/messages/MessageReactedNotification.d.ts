import Notification from 'flarum/forum/components/Notification';
export default class MessageReactedNotification extends Notification {
    icon(): string;
    href(): string;
    content(): any[];
    excerpt(): string;
}
