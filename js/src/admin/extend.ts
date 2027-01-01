import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';
import SettingsPage from './components/SettingsPage';
import commonExtend from '../common/extend';

export default [
  ...commonExtend,

  new Extend.Admin()
    .permission(
      () => ({
        icon: 'far fa-thumbs-up',
        label: app.translator.trans('fof-reactions.admin.permissions.react_posts_label'),
        permission: 'discussion.reactPosts',
      }),
      'reply'
    )
    .permission(
      () => ({
        icon: 'fas fa-info-circle',
        label: app.translator.trans('fof-reactions.admin.permissions.see_reactions_label'),
        permission: 'discussion.canSeeReactions',
        allowGuest: true,
      }),
      'view'
    )
    .permission(
      () => ({
        icon: 'fas fa-trash',
        label: app.translator.trans('fof-reactions.admin.permissions.delete_post_reactions_label'),
        permission: 'discussion.deleteReactionsPosts',
      }),
      'moderate'
    )
    .permission(
      () =>
        'flarum-messages' in flarum.extensions
          ? {
              icon: 'far fa-smile',
              label: app.translator.trans('fof-reactions.admin.permissions.react_messages_label'),
              permission: 'dialog.reactMessages',
              allowGuest: false,
            }
          : null,
      'start',
      93
    )
    .section(() => ({
      id: 'limits',
      icon: 'fas fa-stopwatch',
      label: app.translator.trans('fof-reactions.admin.page.settings.limits.legend'),
      description: app.translator.trans('fof-reactions.admin.page.settings.limits.help', {
        permission: app.translator.trans('core.admin.permissions.post_without_throttle_label'),
      }),
    }))
    .setting(
      () => ({
        setting: 'fof-reactions.memberReactionLimit',
        section: 'limits',
        type: 'number',
        min: 0,
        label: app.translator.trans('fof-reactions.admin.page.settings.limits.member-label'),
      }),
      20
    )
    .setting(
      () => ({
        setting: 'fof-reactions.guestReactionLimit',
        section: 'limits',
        type: 'number',
        min: 0,
        label: app.translator.trans('fof-reactions.admin.page.settings.limits.guest-label'),
        help: app.translator.trans('fof-reactions.admin.page.settings.limits.guest-help'),
      }),
      10
    )
    .page(SettingsPage),
];
