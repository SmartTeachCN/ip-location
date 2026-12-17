import app from 'flarum/admin/app';
import DatabaseControl from './components/DatabaseControl';
import RecalculateControl from './components/RecalculateControl';

app.initializers.add('ffans-ip-location', () => {
  app.extensionData
    .for('ffans-ip-location')
    .registerSetting(
      {
        setting: 'ffans-ip-location.display_on_profile',
        type: 'boolean',
        label: app.translator.trans('ffans-ip-location.admin.settings.display_on_profile_label'),
        help: app.translator.trans('ffans-ip-location.admin.settings.display_on_profile_help'),
      },
      100,
    )
    .registerSetting(
      {
        setting: 'ffans-ip-location.enabled',
        type: 'boolean',
        label: app.translator.trans('ffans-ip-location.admin.settings.enabled_label'),
        help: app.translator.trans('ffans-ip-location.admin.settings.enabled_help'),
      },
      90,
    )
    .registerSetting(
      {
        setting: 'ffans-ip-location.display_position',
        type: 'select',
        options: {
          footer: app.translator.trans('ffans-ip-location.admin.settings.position_options.footer'),
          header: app.translator.trans('ffans-ip-location.admin.settings.position_options.header'),
        },
        label: app.translator.trans('ffans-ip-location.admin.settings.position_label'),
      },
      80,
    )
    .registerSetting(
      {
        setting: 'ffans-ip-location.show_unknown',
        type: 'boolean',
        label: app.translator.trans('ffans-ip-location.admin.settings.show_unknown_label'),
        help: app.translator.trans('ffans-ip-location.admin.settings.show_unknown_help'),
      },
      70,
    )
    .registerSetting(() => m(DatabaseControl), 60)
    .registerSetting(() => m(RecalculateControl), 50);
});
