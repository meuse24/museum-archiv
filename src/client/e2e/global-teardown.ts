import { runFixture } from './fixture';

export default function globalTeardown() {
  runFixture('cleanup');
}
