/* Free tools. Everything runs in the browser. */
(function () {
    'use strict';

    var GSM = '@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà';
    var GSM_DOUBLE = '^{}\\[~]|€\f';

    /** Counts SMS parts. A character that takes two places is never split between parts. */
    function smsParts(text) {
        var characters = Array.from(text);
        var special = characters.filter(function (c) { return GSM.indexOf(c) === -1 && GSM_DOUBLE.indexOf(c) === -1; });
        var unicode = special.length > 0;
        var size = function (c) { return unicode ? c.length : (GSM_DOUBLE.indexOf(c) === -1 ? 1 : 2); };
        var total = characters.reduce(function (sum, c) { return sum + size(c); }, 0);
        var single = unicode ? 70 : 160;
        var each = unicode ? 67 : 153;
        var parts = total ? 1 : 0;
        var left = single - total;

        if (total > single) {
            var used = 0;
            characters.forEach(function (c) {
                if (used + size(c) > each) { parts++; used = 0; }
                used += size(c);
            });
            left = each - used;
        }

        return { parts: parts, count: total, left: left, unicode: unicode, special: Array.from(new Set(special)) };
    }

    function lines(value) {
        return value.split(/[\s,]+/).map(function (v) { return v.trim(); }).filter(Boolean);
    }

    function dnsRecords(input) {
        var domain = input.domain.trim().toLowerCase().replace(/^https?:\/\//, '').replace(/^www\./, '').replace(/\/.*$/, '');
        var includes = lines(input.includes).map(function (v) { return v.replace(/^include:/i, ''); });
        var ips = lines(input.ips);
        var problems = [];
        var spf = ['v=spf1'];

        if (!/^([a-z0-9-]+\.)+[a-z0-9-]{2,}$/.test(domain)) { problems.push('Enter your domain, such as example.com.'); }
        if (input.mx) { spf.push('mx'); }
        ips.forEach(function (ip) {
            var v4 = /^(\d{1,3})\.(\d{1,3})\.(\d{1,3})\.(\d{1,3})(\/\d{1,2})?$/.exec(ip);
            if (v4 && v4.slice(1, 5).every(function (n) { return Number(n) < 256; })) { spf.push('ip4:' + ip); }
            else if (ip.indexOf(':') !== -1 && /^[0-9a-f:.]+(\/\d{1,3})?$/i.test(ip)) { spf.push('ip6:' + ip); }
            else { problems.push(ip + ' is not an IP address.'); }
        });
        includes.forEach(function (name) {
            if (/^([a-z0-9_-]+\.)+[a-z0-9-]{2,}$/i.test(name)) { spf.push('include:' + name); }
            else { problems.push(name + ' is not a valid name.'); }
        });
        if (includes.length + (input.mx ? 1 : 0) > 10) { problems.push('SPF allows at most 10 lookups. Remove services you no longer use.'); }
        if (spf.length === 1) { problems.push('Add at least one service or server, or this record says nobody may send email for you.'); }
        spf.push('~all');

        var dmarc = 'v=DMARC1; p=' + input.policy;
        if (/^[^\s@;,]+@[^\s@;,]+\.[^\s@;,]+$/.test(input.reports.trim())) { dmarc += '; rua=mailto:' + input.reports.trim(); }
        else { problems.push('Add an email address for reports, or you will not see who sends as your domain.'); }

        return { spfName: domain, spf: spf.join(' '), dmarcName: '_dmarc.' + domain, dmarc: dmarc, problems: problems };
    }

    function warmupPlan(start, target, growth) {
        var days = [];
        var today = Math.min(start, target);
        var total = 0;

        while (days.length < 400) {
            total += today;
            days.push({ emails: today, total: total });
            if (today >= target) { break; }
            today = Math.min(target, Math.max(today + 1, Math.round(today * (1 + growth / 100))));
        }

        return days;
    }

    var $ = function (id) { return document.getElementById(id); };
    var show = function (id, text) { $(id).textContent = text; };
    var whole = function (id, low, high) { return Math.min(high, Math.max(low, Math.floor(Number($(id).value)) || low)); };

    var views = {
        'sms-length-calculator': function () {
            var sms = smsParts($('sms-text').value);
            var cost = sms.parts * whole('sms-people', 1, 1e9) * Math.max(0, Number($('sms-price').value) || 0);
            show('sms-parts', sms.parts);
            show('sms-count', sms.count);
            show('sms-left', sms.left);
            show('sms-cost', cost.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
            show('sms-note', sms.unicode
                ? 'These characters cut the limit to 70: ' + sms.special.slice(0, 12).join(' ') + '. Replace them with basic ones to fit 160.'
                : 'Every character is in the basic SMS alphabet, so one part holds 160.');
        },
        'spf-dmarc-generator': function () {
            var dns = dnsRecords({ domain: $('dns-domain').value, includes: $('dns-includes').value, ips: $('dns-ips').value, mx: $('dns-mx').checked, policy: $('dns-policy').value, reports: $('dns-reports').value });
            show('dns-spf-name', dns.spfName);
            show('dns-spf', dns.spf);
            show('dns-dmarc-name', dns.dmarcName);
            show('dns-dmarc', dns.dmarc);
            show('dns-note', dns.problems.join(' '));
        },
        'email-warmup-planner': function () {
            var plan = warmupPlan(whole('warm-start', 1, 1e7), whole('warm-target', 1, 1e7), whole('warm-growth', 5, 100));
            show('warm-days', plan.length);
            show('warm-total', plan[plan.length - 1].total.toLocaleString('en-US'));
            $('warm-rows').replaceChildren.apply($('warm-rows'), plan.map(function (day, i) {
                var row = document.createElement('tr');
                [i + 1, day.emails, day.total].forEach(function (value) {
                    var cell = document.createElement('td');
                    cell.textContent = value.toLocaleString('en-US');
                    row.appendChild(cell);
                });
                return row;
            }));
        }
    };

    window.ForgeTools = { smsParts: smsParts, dnsRecords: dnsRecords, warmupPlan: warmupPlan };

    var tool = document.querySelector('[data-tool]');
    if (tool && views[tool.dataset.tool]) {
        tool.addEventListener('input', views[tool.dataset.tool]);
        views[tool.dataset.tool]();
    }
})();
