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

    cantoUC = $.fn[pluginName] = $[pluginName] = function (options, callback) {
        /*! options.env:   flightbycanto.com/staging.cantoflight.com/canto.com/canto.global/canto.de
        */
        settings(options);
        if (!$("#cantoUCPanel").length) {
            createIframe();
            addEventListener();
            initCantoTag();
            addOriginTrials(options);
        }

        window.onmessage=function(event){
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
                receiver.postMessage(tokenInfo, '*');
            } else if(data && data.type == "cantoLogout"){
                //clear token and close the frame.
                tokenInfo = {};
                $(".canto-uc-iframe-close-btn").trigger("click");

            } else if(data && data.type == "cantoInsertImage"){
                $(".canto-uc-iframe-close-btn").trigger("click");
                // insertImageToCantoTag(cantoURL);
                callback(currentCantoTagID, data.assetList);

            } else if(data && data.accessToken){
                tokenInfo = data;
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

    /*--------------------------load iframe content---------------------------------------*/
    function loadIframeContent() {

        var cantoLoginPage = "https://oauth." + env + "/oauth/api/oauth2/universal/authorize?response_type=code&app_id=" + appId + "&redirect_uri=http://loacalhost:3000&state=abcd";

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

    function addOriginTrials(options) {
        const tokenObj = {
          "flightbycanto.com": "A2joJ2+MJic/ssmSn/kNT0YrywIgylyUS2OdbLLScFs+h0ujAtvTebrroG9RU4WZle4CIrEQxg/0onJZSC6TrQgAAAB2eyJvcmlnaW4iOiJodHRwczovL2ZsaWdodGJ5Y2FudG8uY29tOjQ0MyIsImZlYXR1cmUiOiJUcGNkIiwiZXhwaXJ5IjoxNzM1MzQzOTk5LCJpc1N1YmRvbWFpbiI6dHJ1ZSwiaXNUaGlyZFBhcnR5Ijp0cnVlfQ==",
          "staging.cantoflight.com":
            "A1r+IV8TDNq/+K6a2Kf14CMCuk0uOzO+ZgpRrKtDmyukqSkmjw/7Htiwcd/RjBdxAR6S1lFssesNAxBJYjqk4A0AAAB0eyJvcmlnaW4iOiJodHRwczovL2NhbnRvZmxpZ2h0LmNvbTo0NDMiLCJmZWF0dXJlIjoiVHBjZCIsImV4cGlyeSI6MTczNTM0Mzk5OSwiaXNTdWJkb21haW4iOnRydWUsImlzVGhpcmRQYXJ0eSI6dHJ1ZX0=",
          "canto.com":
            "A2zG8sBo7zQVDOWpOiU7Z114yes5UQ+JSRfr+TUL/jPEaidzZTxPrSygu3eRQk5HNewH2lU/MLVXLeI0kCOj2wEAAABueyJvcmlnaW4iOiJodHRwczovL2NhbnRvLmNvbTo0NDMiLCJmZWF0dXJlIjoiVHBjZCIsImV4cGlyeSI6MTczNTM0Mzk5OSwiaXNTdWJkb21haW4iOnRydWUsImlzVGhpcmRQYXJ0eSI6dHJ1ZX0=",
          "canto.global":
            "AyZndV90f+0+TIJ72hGdVl3dek6zkmTe+RNuHy9w3tqoyyHcvHhrxHnhT8RQy9Z31TsalA896UOdYgbzhF6HoQUAAABxeyJvcmlnaW4iOiJodHRwczovL2NhbnRvLmdsb2JhbDo0NDMiLCJmZWF0dXJlIjoiVHBjZCIsImV4cGlyeSI6MTczNTM0Mzk5OSwiaXNTdWJkb21haW4iOnRydWUsImlzVGhpcmRQYXJ0eSI6dHJ1ZX0=",
          "canto.de":
            "Aw1Ld4VLoeug8GfsUqJ9Z0+ty5f8JFW2SQV5DIVnecR3K8KydpwUYuqtXqqo2t+fyNNZtcyQgzEXl8Gh2nvoiQQAAABteyJvcmlnaW4iOiJodHRwczovL2NhbnRvLmRlOjQ0MyIsImZlYXR1cmUiOiJUcGNkIiwiZXhwaXJ5IjoxNzM1MzQzOTk5LCJpc1N1YmRvbWFpbiI6dHJ1ZSwiaXNUaGlyZFBhcnR5Ijp0cnVlfQ==",
          "ca.canto.com":
            "Anl90rMeR0lWIs1n7Sdg3ntZJQqHUTVAm5p9m7EkKCPbNRbM+5MIMhTak0B0r2EJoUyJ77b8Z/yY/uqQ+5kMAQYAAABaeyJvcmlnaW4iOiJodHRwczovL2NhbnRvLmNvbTo0NDMiLCJmZWF0dXJlIjoiVHBjZCIsImV4cGlyeSI6MTczNTM0Mzk5OSwiaXNTdWJkb21haW4iOnRydWV9",
          "cantodemo.com":""
        };
        appToken = tokenObj[options.env];
        const otMeta = document.createElement("meta");
        otMeta.httpEquiv = "origin-trial";
        otMeta.content = `${appToken}`;
        document.head.append(otMeta);
    }


}(jQuery, document, window));