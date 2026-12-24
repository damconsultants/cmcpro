/*!
    Cmcpro Universal Connector 1.2.0
    Dependencies on jQuery.
*/
(function ($, document, window) {
    var cantoUC,
    pluginName = "cantoUC",
    redirectUri = "",
    tokenInfo = {},
    env = "flightbycanto.com",  //flightbycanto.com/staging.cantoflight.com/canto.com/canto.global/canto.de
    appId = "f5ecd6095ebb469691b7398e4945eb44",
    callback,
    currentCantoTagID,
    formatDistrict,
    contentPage,
    scheme;

    var allowedEnvSuffixes = [
        "flightbycanto.com",
        "staging.cantoflight.com",
        "canto.com",
        "canto.global",
        "canto.de",
        "cantodemo.com"
    ];

    function isAllowedMessageOrigin(origin) {
        if (!origin) {
            return false;
        }
        if (origin === window.location.origin) {
            return true;
        }
        var host;
        try {
            host = new URL(origin).hostname;
        } catch (e) {
            return false;
        }
        if (!/^[a-z0-9.-]+$/i.test(host)) {
            return false;
        }
        var suffixes = allowedEnvSuffixes.slice();
        if (env) {
            suffixes.push(env);
        }
        for (var i = 0; i < suffixes.length; i++) {
            if (host === suffixes[i] || host.slice(-(suffixes[i].length + 1)) === "." + suffixes[i]) {
                return true;
            }
        }
        return false;
    }

    function getContentPageOrigin() {
        try {
            return new URL(contentPage, window.location.href).origin;
        } catch (e) {
            return window.location.origin;
        }
    }

    function randomState() {
        var bytes = new Uint8Array(16);
        (window.crypto || window.msCrypto).getRandomValues(bytes);
        var hex = "";
        for (var i = 0; i < bytes.length; i++) {
            hex += ("0" + bytes[i].toString(16)).slice(-2);
        }
        return hex;
    }

    cantoUC = $.fn[pluginName] = $[pluginName] = function (options, callback) {
        /*! options.env:   flightbycanto.com/staging.cantoflight.com/canto.com/canto.global/canto.de
        */
        settings(options);
        if (!$("#cantoUCPanel").length) {
            createIframe();
            addEventListener();
            initCantoTag();
        }

        window.onmessage=function(event){
            if (!isAllowedMessageOrigin(event.origin)) {
                return;
            }
            var data = event.data;
            if (data.refreshToken) {
                let inputHidden = document.getElementById("canto_compact_account");
                if (inputHidden) {
                    inputHidden.value = data.refreshToken;
                } else {
                    inputHidden = document.createElement("input");
                    inputHidden.name = "canto_compact_account";
                    inputHidden.id = "canto_compact_account";
                    inputHidden.type = "hidden";
                    inputHidden.value = data.refreshToken;
                    document.body.append(inputHidden);
                }
            }
            if(data && data.type == "getTokenInfo"){
                var receiver = document.getElementById('cantoUCFrame').contentWindow;
                tokenInfo.formatDistrict = formatDistrict;
                tokenInfo.scheme = scheme;
                receiver.postMessage(tokenInfo, getContentPageOrigin());
            } else if(data && data.type == "cantoLogout"){
                //clear token and close the frame.
                tokenInfo = {};
                clearToken();
                $(".canto-uc-iframe-close-btn").trigger("click");

            } else if(data && data.type == "cantoInsertImage"){
                $(".canto-uc-iframe-close-btn").trigger("click");
                // insertImageToCantoTag(cantoURL);
                // Forward the auth token so the server can download /direct/ assets
                // (the token stays out of the URL; it is posted and sent as a header).
                callback(currentCantoTagID, data.assetList, {
                    accessToken: tokenInfo.accessToken || "",
                    tokenType: tokenInfo.tokenType || "Bearer"
                });

            } else if(data && data.accessToken){
                tokenInfo = data;
                persistToken(tokenInfo);
                $("#cantoUCFrame").attr("src", contentPage);
            }

        };
    };
    function settings(options){
        var envObj = {
            "flightbycanto.com":"f5ecd6095ebb469691b7398e4945eb44",
            "staging.cantoflight.com":"f18c8f3b79644b168cad5609ff802085",
            "canto.com":"a9dc81b1bf9d492f8ee3838302d266b2",
            "au.canto.com":"183314799b234d92899125dcb603102e",
            "ca.canto.com":"e7135823e3d046468287e835008da493",
            "canto.global":"f87b44d366464dfdb4867ab361683c96",
			"canto.de":"e7135823e3d046468287e835008da493",
            "cantodemo.com":"de5c606732a34b44b99ec20c40f6cb5e",
        };
        env = options.env;
        appId = envObj[env];
        formatDistrict = options.extensions;
        contentPage = options.contentPage;
        scheme = options.scheme;
    }
    function addEventListener() {

        $(document).on('click',".canto-uc-iframe-close-btn", function(e){
            $("#cantoUCPanel").addClass("hidden");
            $("#cantoUCFrame").attr("src", "");
        })
        .on('click', ".canto-pickup-img-btn", function(e){
            currentCantoTagID = $(e.target).closest("canto").attr("id");
            $("#cantoUCPanel").removeClass("hidden");
            loadIframeContent();
        });
    }
    /*--------------------------load iframe content---------------------------------------*/
    function initCantoTag(){
        var body = $("body");
        var cantoTag = body.find("canto");
        var imageHtml = '<button class="canto-pickup-img-btn">+ Insert Files from Cmcpro</button>';

        cantoTag.append(imageHtml);
    }

    /*------ Persist the Canto token in localStorage so every context (the product
       page AND the PageBuilder iframe, which is a separate connector instance) shares
       one sign-in instead of each showing the login screen. Kept for a safety window
       shorter than the token lifetime; cleared on logout. ------*/
    var CMCPRO_TOKEN_KEY = "cmcpro_canto_token";
    var CMCPRO_TOKEN_TTL = 40 * 60 * 1000; // ~40 min (access token usually lasts ~1h)
    function persistToken(info) {
        try {
            if (info && info.accessToken && window.localStorage) {
                localStorage.setItem(CMCPRO_TOKEN_KEY, JSON.stringify({ t: info, ts: Date.now() }));
            }
        } catch (e) {}
    }
    function restoreToken() {
        try {
            if (!window.localStorage) { return null; }
            var raw = localStorage.getItem(CMCPRO_TOKEN_KEY);
            if (!raw) { return null; }
            var o = JSON.parse(raw);
            if (o && o.t && o.t.accessToken && o.ts && (Date.now() - o.ts) < CMCPRO_TOKEN_TTL) {
                return o.t;
            }
            localStorage.removeItem(CMCPRO_TOKEN_KEY); // stale / expired
        } catch (e) {}
        return null;
    }
    function clearToken() {
        try { if (window.localStorage) { localStorage.removeItem(CMCPRO_TOKEN_KEY); } } catch (e) {}
    }

    /*--------------------------load iframe content---------------------------------------*/
    function loadIframeContent() {

        var cantoLoginPage = "https://oauth." + env + "/oauth/api/oauth2/universal/authorize?response_type=code&app_id=" + appId + "&redirect_uri=" + encodeURIComponent("http://localhost:3000") + "&state=" + randomState();

        if (!tokenInfo.accessToken) {
            var restored = restoreToken();
            if (restored) { tokenInfo = restored; }
        }
        if(tokenInfo.accessToken){
            $("#cantoUCFrame").attr("src", contentPage);
        } else {
            $("#cantoUCFrame").attr("src", cantoLoginPage);
        }
    }
    /*--------------------------add iframe---------------------------------------*/
    function createIframe() {
        var body = $("body");
        var iframeHtml = '<div class="canto-uc-frame hidden" id="cantoUCPanel">';
        iframeHtml += '<div class="header">';
        iframeHtml += '<div class="title">Cmcpro Content</div>';
        iframeHtml += '<div class="close-btn icon-s-closeicon-16px canto-uc-iframe-close-btn"></div>';
        iframeHtml += '</div>';
        iframeHtml += '<iframe id="cantoUCFrame" class="canto-uc-subiframe" src=""></iframe>';
        iframeHtml += '</div>';

        body.append(iframeHtml);
    }
    /*--------------------------load file---------------------------------------*/
    function dynamicLoadJs(url, callback) {
        var head = document.getElementsByTagName('head')[0];
        var script = document.createElement('script');
        script.type = 'text/javascript';
        script.src = url;
        if(typeof(callback)=='function'){
            script.onload = script.onreadystatechange = function () {
                if (!this.readyState || this.readyState === "loaded" || this.readyState === "complete"){
                    callback();
                    script.onload = script.onreadystatechange = null;
                }
            };
        }
        head.appendChild(script);
    }
    function dynamicLoadCss(url) {
        var head = document.getElementsByTagName('head')[0];
        var link = document.createElement('link');
        link.type='text/css';
        link.rel = 'stylesheet';
        link.href = url;
        head.appendChild(link);
    }



}(jQuery, document, window));