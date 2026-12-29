<?php
// Copy to config.php on the server and fill in. Never commit config.php.
return [
  'db' => [
    'dsn'  => 'mysql:host=localhost;dbname=dossier;charset=utf8mb4', // SiteGround MySQL
    'user' => 'dossier_user',
    'pass' => 'CHANGE_ME',
  ],
  'base_url' => 'https://dossier.cfbdepth.com',
  // Google service account JSON key (read-only access to the sheets). Keep outside public/.
  'google_key_file' => __DIR__ . '/secrets/google-service-account.json', // upload the JSON key here
  'sheets' => [
    'positions' => [
      'QB' => ['id' => '1S-etUuiZOxcMrcdyilrPeCI3naS9UHJu7dufEtRRHgo', 'tab' => 'QB'],
      'RB' => ['id' => '1vctfL8jdfrsGdl5xSwfKGpOIZ1wnvPMhw_X-MTlst68', 'tab' => 'RB'],
      'WR' => ['id' => '12RY5teq8_vPtjyzGrqINGiNo2w2M_jq7Zrafm4n9eBo', 'tab' => 'WR'],
      'TE' => ['id' => '1FY0vOpz1HHk4rBKFKTO95rN_VQhJeqyzhKqtVXhnaJQ', 'tab' => 'TE'],
      'OL' => ['id' => '1ErrZxc9zP6MPUz5FKWpcGjFYSqq_dwdlWEatyrRePWw', 'tab' => 'OL'],
      'DL' => ['id' => '1lTYXoKh9wH0P7crfnMD47VqZhLI7hd-Y-itJB3O2hZ8', 'tab' => 'DL'],
      'LB' => ['id' => '1HlQ7l5ahRxpjKWfviisHvX-17xk5df5aGy6r6QkAjow', 'tab' => 'LB'],
      'DB' => ['id' => '1aH5CaZ-Uv9NxpK4A0S3ZAOTt90IuxcC6MhlNYdLDAP0', 'tab' => 'DB'],
      'KP' => ['id' => '10J6EDXtSQSO6CQ7SmzNdqLRABQ95b0jkKnbiWBsoogI', 'tab' => 'KP'],
      'LS' => ['id' => '1FrqUKA_6l2TtgFqOS2QfwwKHC6CpyZMc2FHlm5MEyQg', 'tab' => 'LS'],
    ],
    'master' => '1Py9PYBqJDhWyXe0RjAk8mkzaeohL4kqSkKckGfwvYiw', // 700 MASTER (Schools, Coaches Import)
    'coaches' => '14lIvm5CnYIGNRS0V3vG71HXL5_R2XuBxPOh6Cs1HbKA', // 7 Coaches NEW (coach tracker: play-callers, styles, numbers)
  ],
  'mail_from' => 'dossier@cfbdepth.com',
  // Long random text, used once to open https://dossier.cfbdepth.com/setup?key=...  Delete this line after setup.
  'setup_key' => '',
  // Set to true only while troubleshooting: shows the error message on screen.
  'debug' => false,
];
