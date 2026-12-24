import Model from 'flarum/common/Model';
import type User from 'flarum/common/models/User';
import type Reaction from '../../common/models/Reaction';

export default class DialogMessageReaction extends Model {
  userId() {
    return Model.attribute<number>('userId').call(this);
  }

  dialogMessageId() {
    return Model.attribute<number>('dialogMessageId').call(this);
  }

  reactionId() {
    return Model.attribute<number>('reactionId').call(this);
  }

  reactedAt() {
    return Model.attribute('reactedAt', Model.transformDate).call(this);
  }

  user() {
    return Model.hasOne<User>('user').call(this);
  }

  reaction() {
    return Model.hasOne<Reaction>('reaction').call(this);
  }
}
