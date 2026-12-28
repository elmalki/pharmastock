/**
 * Shim charge via NODE_OPTIONS=--require avant le CLI Capacitor.
 *
 * Sur cette machine, os.userInfo() leve ERR_SYSTEM_ERROR
 * (uv_os_get_passwd -> ENOENT) des que node tourne hors session de
 * login : getpwuid n'est pas resolvable. @ionic/utils-terminal appelle
 * userInfo() au chargement du module, donc `cap sync` crashe avant
 * meme de commencer. On ne remplace la valeur que si l'appel reel
 * echoue — dans un terminal normal le comportement est inchange.
 */
const os = require('os');
const real = os.userInfo.bind(os);

os.userInfo = function userInfo(options) {
  try {
    return real(options);
  } catch {
    return {
      uid: typeof process.getuid === 'function' ? process.getuid() : -1,
      gid: typeof process.getgid === 'function' ? process.getgid() : -1,
      username: process.env.USER || process.env.LOGNAME || 'user',
      homedir: process.env.HOME || os.homedir(),
      shell: process.env.SHELL || '/bin/sh',
    };
  }
};
