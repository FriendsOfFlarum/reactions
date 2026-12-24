import Model from 'flarum/common/Model';
import type User from 'flarum/common/models/User';
import type Reaction from '../../common/models/Reaction';
export default class DialogMessageReaction extends Model {
    userId(): number;
    dialogMessageId(): number;
    reactionId(): number;
    reactedAt(): Date | null | undefined;
    user(): false | User;
    reaction(): false | Reaction;
}
