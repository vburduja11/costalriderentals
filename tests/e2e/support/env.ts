// Environment for every PHP process the QA suite starts: the separate coastal_ride_test
// database, mail to the log, jobs inline, MFA off for the QA logins.
export const QA_DB_ENV = {
  APP_ENV: 'local',
  APP_DEBUG: 'true',
  APP_URL: 'http://127.0.0.1:8001',
  DB_DATABASE: 'coastal_ride_test',
  ADMIN_MFA_REQUIRED: 'false',
  MAIL_MAILER: 'log',
  QUEUE_CONNECTION: 'sync',
  DEBUGBAR_ENABLED: 'false',
};
