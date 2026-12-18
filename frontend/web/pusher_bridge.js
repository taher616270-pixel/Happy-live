(function () {
  "use strict";

  // Happy Live chat realtime bridge (pusher-js). Flutter polls drain() for
  // events; polling sync by serverSeq remains the catch-up path on reconnect.
  let pusher = null;
  let queue = [];
  const channels = new Map();

  function push(channel, event, data) {
    queue.push({ channel: channel, event: event, data: data == null ? null : data });
    if (queue.length > 500) queue = queue.slice(queue.length - 500);
  }

  window.happyLivePusher = {
    connect: function (key, cluster, authEndpoint, token) {
      try {
        if (!window.Pusher || !key || !cluster) return "unavailable";
        if (pusher) return pusher.connection.state || "connected";
        pusher = new window.Pusher(key, {
          cluster: cluster,
          forceTLS: true,
          authorizer: function (channel) {
            return {
              authorize: function (socketId, callback) {
                fetch(authEndpoint, {
                  method: "POST",
                  headers: {
                    "Content-Type": "application/json",
                    Authorization: "Bearer " + token,
                  },
                  body: JSON.stringify({
                    socket_id: socketId,
                    channel_name: channel.name,
                  }),
                })
                  .then(function (r) {
                    return r.json().then(function (d) {
                      if (!r.ok) throw new Error((d && d.error) || "auth_failed");
                      return d;
                    });
                  })
                  .then(function (d) { callback(null, d); })
                  .catch(function (e) { callback(e); });
              },
            };
          },
        });
        pusher.connection.bind("state_change", function (states) {
          push("", "connection", { state: states.current });
        });
        pusher.connection.bind("error", function (err) {
          push("", "connection_error", { message: String((err && err.message) || err || "") });
        });
        return pusher.connection.state || "connecting";
      } catch (e) {
        return "unavailable";
      }
    },
    subscribe: function (name) {
      try {
        if (!pusher || !name) return "unavailable";
        if (channels.has(name)) return "subscribed";
        const channel = pusher.subscribe(name);
        channels.set(name, channel);
        channel.bind_global(function (event, data) {
          push(name, event, data);
        });
        return "subscribed";
      } catch (e) {
        return "unavailable";
      }
    },
    unsubscribe: function (name) {
      try {
        if (pusher && name) pusher.unsubscribe(name);
        channels.delete(name);
      } catch (e) {}
      return "ok";
    },
    triggerTyping: function (name, userId) {
      try {
        const channel = channels.get(name);
        if (channel && channel.trigger) {
          channel.trigger("client-typing", { userId: String(userId || "") });
          return "ok";
        }
      } catch (e) {}
      return "unavailable";
    },
    state: function () {
      return pusher && pusher.connection ? pusher.connection.state : "disconnected";
    },
    drain: function () {
      const out = JSON.stringify(queue);
      queue = [];
      return out;
    },
    disconnect: function () {
      try {
        if (pusher) pusher.disconnect();
      } catch (e) {}
      pusher = null;
      channels.clear();
      queue = [];
      return "ok";
    },
  };
})();
