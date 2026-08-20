import { runFixture } from './fixture';

export default function globalSetup() {
  const credentials = JSON.parse(runFixture('prepare')) as { username: string; password: string };
  process.env.MUSEUM_E2E_USERNAME = credentials.username;
  process.env.MUSEUM_E2E_PASSWORD = credentials.password;
}
