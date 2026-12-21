import type DialogMessage from 'ext:flarum/messages/common/models/DialogMessage';
import type Reaction from '../../common/models/Reaction';
export declare const isPending: (message: DialogMessage) => boolean;
export default function reactToMessage(message: DialogMessage, reaction: Reaction | null, loading: Record<string, boolean>): Promise<void>;
