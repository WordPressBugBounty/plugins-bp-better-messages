<?php
defined( 'ABSPATH' ) || exit;
class Better_Messages_Options
{
    protected  $path ;
    public  $settings ;
    public $defaults;

    const OLD_PAGES = array(
        'bp-better-messages'            => 'better-messages',
        'bp-better-messages-chat-rooms' => 'better-messages-chat-rooms',
        'bp-better-messages-ai'         => 'better-messages-ai',
        'bp-better-messages-account'    => 'better-messages-account',
        'bp-better-messages-pricing'    => 'better-messages-pricing',
        'bp-better-messages-contact'    => 'better-messages-contact',
    );

    const TRANSCRIPTION_MODEL = 'gpt-transcribe';

    const STOPPING_TRANSCRIPTION_MODELS = '/^(whisper-|gpt-4o-(mini-)?transcribe)/';

    public static function instance()
    {
        static  $instance = null ;

        if ( null === $instance ) {
            $instance = new Better_Messages_Options();
            $instance->setup_globals();
            $instance->setup_actions();
        }

        return $instance;
    }

    public function setup_globals()
    {
        $this->path = Better_Messages()->path . '/views/';
        $this->defaults = array(
            'mechanism'                   => 'ajax',
            'template'                    => 'modern',
            'thread_interval'             => 3,
            'site_interval'               => 10,
            'continuousFallback'          => '0',
            'attachmentsFormats'          => array('jpg','jpeg','jpe','png','gif','webp','avif','heic','mp3','m4a','ogg','wav','flac','mp4','mov','webm','pdf','doc','docx','xls','xlsx','ppt','pptx','odt','txt','rtf','csv','zip'),
            'attachmentsRetention'        => 365,
            'attachmentsEnable'           => '0',
            'attachmentsHide'             => '1',
            'attachmentsProxy'            => '0',
            'attachmentsProxyMethod'      => 'php',
            'attachmentsXAccelPrefix'     => '/bm-files/',
            'attachmentsMaxSize'          => wp_max_upload_size() / 1024 / 1024,
            'attachmentsMaxSizeImages'    => 0,
            'attachmentsMaxSizeVideos'    => 0,
            'attachmentsMaxSizeAudio'     => 0,
            'attachmentsMaxSizeOther'     => 0,
            'attachmentsMaxNumber'        => 0,
            'attachmentsUploadMethod'     => 'post',
            'attachmentsRandomizeFilenames'     => '0',
            'attachmentsBrowserEnable'    => '0',
            'attachmentsReplyThumbnail'   => '1',
            'transcodingImageFormat'      => 'original',
            'transcodingImageQuality'     => 85,
            'transcodingImageMaxResolution' => 0,
            'transcodingStripMetadata'    => '0',
            'transcodingVideoFormat'      => 'original',
            'locationEnable'              => '0',
            'locationRestrictRoles'       => [],
            'locationAllowSearch'         => '0',
            'locationAllowNearby'         => '0',
            'locationAllowGeolocate'      => '1',
            'locationHighAccuracy'        => '1',
            'locationPrecision'           => '0',
            'locationTileUrl'             => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
            'locationTileAttribution'     => '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
            'locationGeocoderUrl'         => 'https://nominatim.openstreetmap.org',
            'locationNearbyUrl'           => 'https://overpass-api.de/api/interpreter',
            'locationNearbyRadius'        => 400,
            'locationMaxZoom'             => 19,
            'locationSearchLimit'         => 8,
            'locationDefaultZoom'         => 14,
            'locationSelectedZoom'        => 16,
            'locationDefaultLat'          => '48.85',
            'locationDefaultLng'          => '2.35',
            'locationBubbleMap'           => '1',
            'locationBubbleZoom'          => 15,
            'locationOpenIn'              => 'osm',
            'pollsEnable'                 => '1',
            'pollsPrivate'                => '0',
            'pollsGroupThreads'           => '1',
            'pollsChatRooms'              => '1',
            'pollsGroups'                 => '1',
            'pollsCourses'                => '1',
            'pollsRestrictRoles'          => [],
            'scheduledMessages'           => '0',
            'scheduledRestrictRoles'      => [],
            'transcriptDownload'          => '0',
            'transcriptRestrictRoles'     => [],
            'transcriptKinds'             => [ 'private', 'conversation' ],
            'miniChatsEnable'             => '0',
            'miniWidgetsStyle'            => 'classic',
            'miniWidgetsAnimation'        => '1',
            'bubbleChatHeads'             => '0',
            'bubbleChatHeadsLimit'        => '5',
            'bubbleIcon'                  => 'comment',
            'bubbleCloseOnOutside'        => '0',
            'combinedChatsEnable'         => '0',
            'searchAllUsers'              => '1',
            'disableSubject'              => '0',
            'disableEnterForTouch'        => '1',
            'autoFullScreen'              => '1',
            'tapToOpenMsg'                => '1',
            'mobileSwipeBack'             => '1',
            'mobilePopup'                 => '0',
            'mobileFullScreen'            => '1',
            'chatPage'                    => '0',
            'wooCommerceMessagesSlug'     => 'messages',
            'messagesStatus'              => '0',
            'messagesStatusList'          => '0',
            'messagesStatusDetailed'      => '0',
            'allowDeleteMessages'         => '0',
            'deleteMethod'                => 'delete',
            'fastStart'                   => '1',
            'enableSystemMessages'        => '0',
            'enableSystemMessagesOverride' => '1',
            'enableSystemMessagesUserJoined'      => '1',
            'enableSystemMessagesUserLeft'        => '1',
            'enableSystemMessagesSubjectChanged'  => '1',
            'enableSystemMessagesImageChanged'    => '1',
            'enableSystemMessagesUserPromoted'    => '1',
            'enableSystemMessagesUserDemoted'     => '1',
            'enableSystemMessagesUserKicked'      => '1',
            'enableSystemMessagesUserMuted'       => '1',
            'enableSystemMessagesUserBanned'      => '1',
            'enableSystemMessagesCallStarted'     => '1',
            'systemMessagesUserCooldownSeconds'   => 0,
            'systemMessagesIgnoreInSort'          => '0',
            'systemMessagesTidyJoinLeave'         => '1',
            'systemMessagesShowActor'             => '0',
            'miniThreadsEnable'           => '0',
            'miniFriendsEnable'           => '0',
            'miniAIBotsEnable'            => '0',
            'miniChatRoomsEnable'         => '0',
            'miniUsersEnable'             => '0',
            'combinedAIBotsEnable'        => '0',
            'combinedChatRoomsEnable'     => '0',
            'combinedUsersEnable'         => '0',
            'mobileAIBotsEnable'          => '0',
            'mobileChatRoomsEnable'       => '0',
            'mobileUsersEnable'           => '0',
            'miniWidgetsIconsOnly'        => '0',
            'sidePanelIconsOnly'          => '0',
            'mobileTabsIconsOnly'         => '0',
            'widgetIconMessages'          => '',
            'widgetMessagesShowUnreadCount' => '1',
            'widgetIconFriends'           => '',
            'widgetIconGroups'            => '',
            'widgetIconAIBots'            => '',
            'widgetIconChatRooms'         => '',
            'widgetIconUsers'             => '',
            'widgetIconCourses'           => '',
            'chatRoomsShowOnline'         => '0',
            'participantsSortBy'          => 'join',
            'participantsOnlineFirst'     => '1',
            'friendsMode'                 => '0',
            'singleThreadMode'            => '0',
            'newThreadMode'               => '0',
            'disableGroupThreads'         => '0',
            'oEmbedEnable'                => '1',
            'disableEnterForDesktop'      => '0',
            'allowEnterToSendControl'     => '0',
            'rateLimitReply'              => [],
            'rateLimitReplyMessage'       => 'Your limit for replies is exceeded',
            'rateLimitNewThreadMessage'   => 'You cannot start a new conversation yet. Please try again in %s.',
            'restrictNewThreads'          => [],
            'restrictNewThreadsMessage'   => 'You are not allowed to start new conversations',
            'restrictBadWordsList'        => 'Your message contains a word from blacklist',
            'restrictNewThreadsRemoveNewThreadButton' => '0',
            'restrictNewReplies'          => [],
            'restrictNewRepliesMessage'   => 'You are not allowed to continue conversation',
            'restrictCalls'               => [],
            'restrictCallsMessage'        => 'You are not allowed to make a call',
            'restrictGroupCallsStart'     => [],
            'restrictGroupCallsJoin'      => [],
            'restrictViewMessages'        => [],
            'restrictViewMessagesMessage' => 'Message hidden',
            'restrictViewMiniThreads'     => [],
            'restrictViewMiniFriends'     => [],
            'restrictViewMiniGroups'      => [],
            'restrictViewMiniAIBots'      => [],
            'restrictViewMiniChatRooms'   => [],
            'restrictViewMiniUsers'       => [],
            'restrictViewMiniCourses'     => [],
            'restrictViewSideThreads'     => [],
            'restrictViewSideFriends'     => [],
            'restrictViewSideGroups'      => [],
            'restrictViewSideAIBots'      => [],
            'restrictViewSideChatRooms'   => [],
            'restrictViewSideUsers'       => [],
            'restrictViewSideCourses'     => [],
            'restrictViewMobileThreads'   => [],
            'restrictViewMobileFriends'   => [],
            'restrictViewMobileGroups'    => [],
            'restrictViewMobileAIBots'    => [],
            'restrictViewMobileChatRooms' => [],
            'restrictViewMobileUsers'     => [],
            'restrictViewMobileCourses'   => [],
            'widgetAIBotsDisplayMode'     => 'all',
            'widgetAIBotsIds'             => [],
            'widgetChatRoomsDisplayMode'  => 'all',
            'widgetChatRoomsIds'          => [],
            'widgetUsersDisplayMode'      => 'all',
            'widgetUsersRoles'            => [],
            'widgetUsersIds'              => [],
            'widgetUsersSortBy'           => 'last_active',
            'widgetUsersOnlineOnly'       => '0',
            'widgetUsersOnlineFirst'      => '0',
            'widgetUsersShowOnlineCount'  => '0',
            'widgetFriendsHideWhenEmpty'  => '0',
            'widgetGroupsHideWhenEmpty'   => '0',
            'widgetCoursesHideWhenEmpty'  => '0',
            'widgetAIBotsHideWhenEmpty'   => '0',
            'widgetChatRoomsHideWhenEmpty' => '0',
            'widgetUsersHideWhenEmpty'    => '0',
            'widgetFriendsShowSearch'     => '1',
            'widgetGroupsShowSearch'      => '1',
            'widgetCoursesShowSearch'     => '1',
            'widgetAIBotsShowSearch'      => '1',
            'widgetChatRoomsShowSearch'   => '1',
            'chatRoomsJoinOnClick'        => '1',
            'chatRoomsShowLastMessage'    => '0',
            'widgetUsersShowSearch'       => '1',
            'restrictMobilePopup'         => [],
            'videoCalls'                  => '0',
            'audioCalls'                  => '0',
            'userListButton'              => '0',
            'UMuserListButton'            => '1',
            'combinedView'                => '1',
            'enablePushNotifications'     => '0',
            'pushNotificationsLogic'      => 'offline',
            'pushShowName'                => '1',
            'pushShowPhoto'               => '1',
            'pushShowConversation'        => '0',
            'pushShowText'                => '0',
            'pushEncryption'              => '0',
            'colorGeneral'                => '#21759b',
            'encryptionEnabled'           => '1',
            'encryptionLocal'             => '0',
            'e2eEncryption'               => '0',
            'e2eDefault'                  => '0',
            'e2eForceSend'                => '0',
            'e2eAllowGuests'              => '0',
            'e2eUnlockPassword'           => '1',
            'e2eUnlockPasskey'            => '1',
            'e2eUnlockDevice'             => '1',
            'stickersProvider'            => '',
            'stickerPacksHash'            => '',
            'stickerSuggestions'          => '0',
            'stipopApiKey'                => '',
            'stipopLanguage'              => 'en',
            'allowMuteThreads'            => '1',
            'mentionsForceNotifications'  => '0',
            'notifyLevelGroupThreads'     => 'all',
            'notifyLevelGroups'           => 'all',
            'notifyLevelCourses'          => 'all',
            'emailScopeDefault'           => 'all',
            'emailContent'                => 'full',
            'mentionAllPermission'        => 'moderators',
            'groupCallAlerts'             => '1',
            'groupCallAlertsCooldown'     => 30,
            'groupCallAlertsUserLimit'    => 3,
            'callsRevertIcons'            => '0',
            'callsMutedHint'              => '1',
            'callsLocalRecord'            => '1',
            'callsLocalScreenshot'        => '1',
            'callsLocalCaptureTell'       => 'recording',
            'callsMissingBackground'      => 'hold',
            'callRequestTimeLimit'        => '30',
            'callsLimitFriends'           => '0',
            'stopBPNotifications'         => '0',
            'restrictThreadsDeleting'     => '0',
            'disableFavoriteMessages'     => '0',
            'disableSearch'               => '0',
            'enableUnreadFilter'          => '0',
            'disableUserSettings'         => '0',
            'disableNewThread'            => '0',
            'profileVideoCall'            => '0',
            'profileAudioCall'            => '0',
            'directoryAudioCall'          => '0',
            'directoryVideoCall'          => '0',
            'miniChatAudioCall'           => '0',
            'miniChatVideoCall'           => '0',
            'miniChatGroupAudioCall'      => '0',
            'miniChatGroupVideoCall'      => '0',
            'miniChatMaximize'            => '0',
            'disableUsersSearch'          => '0',
            'fixedHeaderHeight'           => '0',
            'mobilePopupLocationBottom'   => 20,
            'rateLimitNewThread'          => 0,
            'notificationsInterval'       => 15,
            'disableOnSiteNotification'   => '0',
            'allowOnSiteNotificationControl' => '0',
            'allowSoundDisable'           => '1',
            'enableGroups'                => '0',
            'enableMiniGroups'            => '0',
            'allowGroupLeave'             => '0',
            'gifsProvider'                => '',
            'giphyApiKey'                 => '',
            'giphyContentRating'          => 'g',
            'giphyLanguage'               => 'en',
            'klipyApiKey'                 => '',
            'klipyLocale'                 => 'en',
            'enableReplies'               => '1',
            'enableSelfReplies'           => '0',
            'enableSelfQuotes'            => '1',
            'messagesMinHeight'           => 450,
            'messagesHeight'              => 650,
            'sideThreadsWidth'            => 320,
            'sidebarCompactMode'          => 'auto',
            'sidebarUserToggle'           => '1',
            'sidebarCompactBreakpoint'    => 0,
            'sidebarHideBreakpoint'       => 0,

            'notificationSound'           => 100,
            'notificationSoundId'         => 0,
            'notificationSoundUrl'        => '',

            'sentSound'                   => 50,
            'sentSoundId'                 => 0,
            'sentSoundUrl'                => '',

            'callSound'                   => 100,
            'callSoundId'                 => 0,
            'callSoundUrl'                => '',

            'dialingSound'                => 50,
            'dialingSoundId'              => 0,
            'dialingSoundUrl'             => '',

            'groupCallSound'              => 100,
            'groupCallSoundId'            => 0,
            'groupCallSoundUrl'           => '',

            'modernLayout'                => 'left',
            'deletedBehaviour'            => 'ignore',
            'unreadCounter'               => 'messages',
            'allowEditMessages'           => '0',
            'editMessageTimeLimit'        => 0,
            'maximumMessageLength'        => 0,
            'maxParticipants'             => 0,
            'spamLevel'                   => 'monitor',
            'spamNewDays'                 => 3,
            'spamNewMessages'             => 3,
            'spamLinksAllowed'            => '',
            'spamContactDetails'          => 'allow',
            'spamMessageRequests'         => 'off',
            'spamMessageRequestsChoice'   => '0',
            'spamGuestsPerHour'           => 0,
            'spamGuestsPerAddress'        => 10,
            'spamDigestHours'             => 3,
            'spamReviewEmails'            => '1',
            'spamRules'                   => array(),
            'enableNiceLinks'             => '1',
            'userStatuses'                => '0',
            'accountRow'                  => '1',
            'markUnread'                  => '1',
            'myProfileButton'             => '1',
            'titleNotifications'          => '1',
            'tabTitleSymbol'              => '',
            'tabTitleBlink'               => '0',
            'tabFavicon'                  => '0',
            'tabFaviconType'              => 'count',
            'tabFaviconShape'             => 'round',
            'tabFaviconColor'             => '#e5383b',
            'tabFaviconTextColor'         => '#ffffff',
            'tabFaviconPosition'          => 'top-right',
            'allowTabNotificationControl' => '0',
            'enableMiniCloseButton'       => '0',
            'enableMiniMaximizeButton'    => '1',
            'bpProfileSlug'               => 'bp-messages',
            'bpGroupSlug'                 => 'bp-messages',
            'mobilePopupLocation'         => 'right',
            'mobileButtonIcon'            => '',
            'mobileOnsiteLocation'        => 'auto',
            'badWordsList'                => '',
            'badWordsHoldList'            => '',
            'badWordsRule'                => Better_Messages_Bad_Words::RULE,
            'badWordsSkipAdmins'          => '0',
            'badWordsSkipRoles'           => array(),
            'badWordsKeepDays'            => 30,
            'groupCallsGroups'            => '0',
            'groupCallsThreads'           => '0',
            'groupCallsChats'             => '0',
            'groupAudioCallsGroups'       => '0',
            'groupAudioCallsThreads'      => '0',
            'groupAudioCallsChats'        => '0',
            'groupCallsEncryption'        => '0',
            'groupCallsPreJoin'           => '1',
            'groupCallsMutedHint'         => '1',
            'groupCallsAutoPip'           => '0',
            'groupCallsLocalRecord'       => 'moderators',
            'groupCallsLocalScreenshot'   => 'moderators',
            'groupAudioCallsLocalRecord'  => 'moderators',
            'groupAudioCallsLocalScreenshot' => 'moderators',
            'groupCallsHandsForAll'       => '0',
            'groupCallLimits'             => [],
            'groupCallMinutesUnit'        => 'people',
            'groupCallQuotaEnds'          => 'finish',
            'groupCallLimitsRooms'        => 'none',
            'plannedCalls'                => '0',
            'plannedCallsRoles'           => [],
            'plannedCallsModerators'      => '0',
            'plannedCallsReminder'        => '1',
            'plannedCallsEnd'             => 'continue',
            'callReactionsPrivate'        => '1',
            'callReactionsGroupVideo'     => '1',
            'callReactionsGroupAudio'     => '1',
            'callReactionsPlacement'      => 'random',
            'callReactionsFrequency'      => 'low',
            'callReactionsList'           => self::default_call_reactions(),
            'callReactionsAnyEmoji'       => '0',
            'allowUsersRestictNewThreads' => '0',
            'enableGroupsEmails'          => '1',
            'enableGroupsPushs'           => '0',
            'desktopFullScreen'           => '1',
            'restrictRoleBlock'           => [],
            'roleListModes'               => [],
            'restrictRoleType'            => 'allow',
            'restrictRoleMessage'         => 'You are not allowed to send messages',
            'friendsOnSiteNotifications'  => '0',
            'groupsOnSiteNotifications'   => '0',
            'enableUsersSuggestions'      => '1',
            'hidePossibleBreakingElements'  => '0',

            'pointsSystem'                  => 'none',
            'pointsAgreementPolicy'         => [],
            'myCredPointType'               => '',

            'myCredNewMessageCharge'        => [],
            'myCredNewMessageChargeTypes'   => ['thread', 'group', 'chat-room'],
            'myCredNewMessageChargeMessage' => 'Not enough points to send a new message.',
            'myCredNewThreadCharge'         => [],
            'myCredNewThreadChargeTypes'    => ['thread', 'group'],
            'myCredNewThreadChargeMessage'  => 'Not enough points to start a new conversation.',
            'myCredCallPricing'         => [],
            'myCredCallPricingStartMessage'  => 'Not enough points to start new call',
            'myCredCallPricingEndMessage'    => 'Not enough points to continue the call',
            'myCredLogNewMessage'            => 'Better Messages for message #{id}',
            'myCredLogNewThread'             => 'Better Messages for new conversation #{id}',
            'myCredLogCallUsage'             => 'Better Messages for call usage #{id}',

            'pointsNewMessageCharge'        => [],
            'pointsNewMessageChargeTypes'   => ['thread', 'group', 'chat-room'],
            'pointsNewMessageChargeMessage' => 'Not enough points to send a new message.',
            'pointsNewThreadCharge'         => [],
            'pointsNewThreadChargeTypes'    => ['thread', 'group'],
            'pointsNewThreadChargeMessage'  => 'Not enough points to start a new conversation.',
            'pointsCallPricing'             => [],
            'pointsCallPricingStartMessage' => 'Not enough points to start new call',
            'pointsCallPricingEndMessage'   => 'Not enough points to continue the call',
            'pointsLogNewMessage'           => 'Better Messages for message #{id}',
            'pointsLogNewThread'            => 'Better Messages for new conversation #{id}',
            'pointsLogCallUsage'            => 'Better Messages for call usage #{id}',

            'pointsBalanceHeader'               => '0',
            'pointsBalanceThreadsList'          => '0',
            'pointsBalanceThreadsListBottom'    => '0',
            'pointsBalanceUserMenu'             => '0',
            'pointsBalanceUserMenuPopup'        => '0',
            'pointsBalanceReplyForm'            => '0',
            'pointsBalanceUrl'                  => '',
            'GamiPressPointType'               => '',
            'GamiPressNewMessageCharge'        => [],
            'GamiPressNewMessageChargeTypes'   => ['thread', 'group', 'chat-room'],
            'GamiPressNewMessageChargeMessage' => 'Not enough points to send a new message.',
            'GamiPressNewThreadCharge'         => [],
            'GamiPressNewThreadChargeTypes'    => ['thread', 'group'],
            'GamiPressNewThreadChargeMessage'  => 'Not enough points to start a new conversation.',
            'GamiPressCallPricing'             => [],
            'GamiPressCallPricingStartMessage' => 'Not enough points to start new call',
            'GamiPressCallPricingEndMessage'   => 'Not enough points to continue the call',
            'GamiPressLogNewMessage'           => 'Better Messages: {user} deducted {points} {points_type} for message #{id} for a new total of {total_points} {points_type}',
            'GamiPressLogNewThread'            => 'Better Messages: {user} deducted {points} {points_type} for new conversation #{id} for a new total of {total_points} {points_type}',
            'GamiPressLogCallUsage'            => 'Better Messages: {user} deducted {points} {points_type} for call usage #{id} for a new total of {total_points} {points_type}',
            'createEmailTemplate'           => '1',
            'emailTemplateSource'           => 'buddypress',
            'emailTemplateMode'             => 'simple',
            'emailLogoId'                   => 0,
            'emailLogoUrl'                  => '',
            'emailPrimaryColor'             => '',
            'emailBackgroundColor'          => '#f4f4f5',
            'emailContentBgColor'           => '#ffffff',
            'emailTextColor'                => '#18181b',
            'emailSubject'                  => '',
            'emailHeaderText'               => '',
            'emailFooterText'               => '',
            'emailButtonText'               => '',
            'emailCustomHtml'               => '',
            'emailUnsubscribeLink'          => '0',
            'notificationsOfflineDelay'     => 15,
            'bbPressAuthorDetailsLink'      => '0',
            'enableGroupsFiles'             => '0',
            'combinedFriendsEnable'         => '0',
            'mobileFriendsEnable'           => '0',
            'combinedGroupsEnable'          => '0',
            'mobileGroupsEnable'            => '0',
            'umProfilePMButton'             => '1',
            'umOnlyFriendsMode'             => '0',
            'umOnlyFollowersMode'           => '0',
            'allowUsersBlock'               => '0',
            'allowReports'                  => '0',
            'restrictBlockUsers'            => [],
            'restrictBlockUsersImmun'       => [],
            'messagesViewer'                => '1',
            'bulkMessagingRoles'            => [],
            'administrationRoles'           => [],
            'enableReactions'               => '1',
            'enableReactionsPopup'          => '1',

            'UMminiFriendsEnable'           => '0',
            'UMcombinedFriendsEnable'       => '0',
            'UMmobileFriendsEnable'         => '0',
            'UMenableGroups'                => '0',
            'UMenableGroupsFiles'           => '0',
            'UMenableGroupsEmails'          => '0',
            'UMenableGroupsPushs'           => '0',
            'UMminiGroupsEnable'            => '0',
            'UMcombinedGroupsEnable'        => '0',
            'UMmobileGroupsEnable'          => '0',

            'peepsoHeader'                  => '1',
            'peepsoHovercard'                => '1',
            'peepsoProfileVideoCall'        => '0',
            'peepsoProfileAudioCall'        => '0',

            'bbRLStandaloneMessages'        => '0',
            'bbRLFullScreen'                => '0',
            'bbRLPageTitle'                 => '0',
            'bbRLHideMiniWidget'            => '0',
            'bbClassicStandaloneMessages'   => '0',
            'bbClassicPageTitle'            => '0',
            'bbClassicHideMiniWidget'       => '0',
            'PSonlyFriendsMode'             => '0',
            'PSminiFriendsEnable'           => '0',
            'PScombinedFriendsEnable'       => '0',
            'PSmobileFriendsEnable'         => '0',
            'PSenableGroups'                => '0',
            'PSenableGroupsFiles'           => '0',
            'PSenableGroupsEmails'          => '0',
            'PSenableGroupsPushs'           => '0',
            'PSminiGroupsEnable'            => '0',
            'PScombinedGroupsEnable'        => '0',
            'PSmobileGroupsEnable'          => '0',

            'PGforceMiniChat'               => '0',
            'PGprofilePMButton'             => '1',
            'PGuserListButton'              => '0',
            'PGenableFriends'               => '0',
            'PGonlyFriendsMode'             => '0',
            'PGminiFriendsEnable'           => '0',
            'PGcombinedFriendsEnable'       => '0',
            'PGmobileFriendsEnable'         => '0',
            'PGenableGroups'                => '0',
            'PGenableGroupsFiles'           => '0',
            'PGenableGroupsEmails'          => '0',
            'PGenableGroupsPushs'           => '0',
            'PGminiGroupsEnable'            => '0',
            'PGcombinedGroupsEnable'        => '0',
            'PGmobileGroupsEnable'          => '0',

            'FcFullScreen'                  => '1',
            'FcPageTitle'                   => '0',
            'FCenableMessageButton'         => '1',
            'FCProfileVideoCall'            => '0',
            'FCProfileAudioCall'            => '0',
            'FCenableGroups'                => '1',
            'FCenableGroupsFiles'           => '0',
            'FCenableGroupsEmails'          => '0',
            'FCenableGroupsPushs'           => '0',
            'FCminiGroupsEnable'            => '0',
            'FCcombinedGroupsEnable'        => '0',
            'FCmobileGroupsEnable'          => '0',
            'FCenableCourses'               => '1',
            'FCminiCoursesEnable'           => '0',
            'FCcombinedCoursesEnable'       => '0',
            'FCmobileCoursesEnable'         => '0',
            'FCcourseChatButton'            => '1',
            'FCcourseInstructorButton'      => '1',
            'FCmenuIcon'                    => '',
            'FCphoneIconPlace'              => 'bottom',
            'FCheaderIconPosition'          => 'end',

            'POLYminiFriendsEnable'         => '0',
            'POLYcombinedFriendsEnable'     => '0',
            'POLYmobileFriendsEnable'       => '0',
            'POLYminiGroupsEnable'          => '0',
            'POLYcombinedGroupsEnable'      => '0',
            'POLYmobileGroupsEnable'        => '0',

            'coursesShowInfoCard'           => '1',
            'enableCoursesEmails'           => '1',
            'enableCoursesPushs'            => '0',

            'TLminiCoursesEnable'           => '0',
            'TLcombinedCoursesEnable'       => '0',
            'TLmobileCoursesEnable'         => '0',
            'LPminiCoursesEnable'           => '0',
            'LPcombinedCoursesEnable'       => '0',
            'LPmobileCoursesEnable'         => '0',
            'LDminiCoursesEnable'           => '0',
            'LDcombinedCoursesEnable'       => '0',
            'LDmobileCoursesEnable'         => '0',
            'MSminiCoursesEnable'           => '0',
            'MScombinedCoursesEnable'       => '0',
            'MSmobileCoursesEnable'         => '0',

            'SDenableProfileButton'         => '1',
            'SDenableAuthorButton'          => '1',
            'SDenableSidebarMessages'       => '1',
            'SDenableDropdownMessages'      => '1',
            'SDenableMobileMessages'        => '1',
            'SDProfileVideoCall'            => '0',
            'SDProfileAudioCall'            => '0',

            'privateThreadInvite'           => '0',
            'reactionsEmojies'              => Better_Messages_Reactions::get_default_reactions(),
            'bpForceMiniChat'               => '0',
            'umForceMiniChat'               => '0',
            'psForceMiniChat'               => '0',
            'emojiSet'                      => 'apple',
            'smileToEmoji'                  => '1',
            'emojiPicker'                   => '1',
            'emojiSpriteDelivery'           => 'cdn',
            'privacyEmbeds'                 => '0',
            'privacyDeleteAttachments'      => '1',
            'attachmentsAllowPhoto'         => '0',
            'onsitePosition'                => 'right',
            'bpFallback'                    => '0',
            'miniChatDisableSync'           => '0',
            'pinnedThreads'                 => '1',
            'enableDrafts'                  => '1',
            'bpAppPush'                     => '0',
            'guestChat'                     => '0',
            'guestChatPage'                 => '0',
            'guestUniqueNames'              => '1',
            'guestNameField'                => 'optional',
            'guestEmailField'               => 'off',
            'guestConfirmBeforeChat'        => '0',
            'guestConsentText'              => '',
            'guestCaptcha'                  => '0',
            'guestPhotos'                   => '0',
            'guestMoveOffer'                => '1',
            'guestDeleteInactiveDays'       => 0,
            'guestDeleteConfirmed'          => '0',
            'profileName'                   => '0',
            'profilePhoto'                  => '0',
            'deleteMessagesOnUserDelete'    => '0',
            'dokanIntegration'              => '0',
            'MultiVendorXIntegration'       => '0',
            'MultiVendorXHideTabWhenDisabled' => '0',
            'wcVendorsIntegration'          => '0',
            'wcfmIntegration'               => '0',
            'wooCommerceIntegration'                  => '0',
            'wooCommerceProductButton'                => '1',
            'wooCommerceProductButtonPlacement'       => 'before_summary',
            'wooCommerceOrderButton'                  => '1',
            'wooCommerceOrderButtonPlacement'         => 'after_order_table',
            'wooCommercePrePurchaseButton'            => '0',
            'wooCommercePrePurchaseCartPlacement'     => 'after_cart_table',
            'wooCommercePrePurchaseCheckoutPlacement' => 'after_order_summary',
            'wooCommerceMyAccountLink'                => '1',
            'wooCommerceProductSupportUser'           => 0,
            'wooCommerceOrderSupportUser'             => 0,
            'wooCommercePrePurchaseSupportUser'       => 0,
            'jetEngineAvatars'              => '0',
            'bookingsAmelia'                => '0',
            'bookingsLatePoint'             => '0',
            'bookingsFluentBooking'         => '0',
            'bookingsSSA'                   => '0',
            'bookingsWordPlus'              => '0',
            'bookingsWordPlusBook'          => '1',
            'bookingsWordPlusBookHeader'    => '1',
            'bookingsWordPlusBookPanel'     => '1',
            'bookingsWordPlusBookMini'      => '1',
            'bookingsWordPlusBookProfile'   => '1',
            'bookingsWordPlusBookVisitors'  => '1',
            'bookingsSupportUser'           => 0,
            'bookingsGroupChats'            => '1',
            'bookingsCallMinutes'           => 10,
            'bookingsCallPending'           => '0',
            'notifyLevelBookings'           => 'all',
            'groupCallsBookings'            => '0',
            'groupAudioCallsBookings'       => '0',
            'hivepressIntegration'          => '0',
            'hivepressMenuItem'             => '0',
            'directoristIntegration'         => '0',
            'directoristListingPageButton'   => '1',
            'directoristListingCardButton'   => '0',
            'directoristAuthorProfileButton' => '1',
            'directoristDashboardTab'        => '1',
            'classifiedListingIntegration'         => '0',
            'classifiedListingListingPageButton'   => '1',
            'classifiedListingListingCardButton'   => '0',
            'classifiedListingAuthorProfileButton' => '1',
            'classifiedListingDashboardTab'        => '1',
            'classifiedListingHeaderButton'        => '0',
            'geodirIntegration'              => '0',
            'geodirSingleListingButton'      => '1',
            'motorsIntegration'              => '0',
            'motorsSingleListingButton'      => '1',
            'motorsListingCardButton'        => '1',
            'motorsDealerProfileButton'      => '1',
            'motorsDashboardTab'             => '1',
            'houzezIntegration'              => '0',
            'houzezPropertyButton'           => '1',
            'houzezAgentButton'              => '1',
            'houzezCardButton'               => '0',
            'houzezDashboardTab'             => '1',
            'houzezDisableNativeMessages'    => '1',
            'realhomesIntegration'           => '0',
            'realhomesPropertyButton'        => '1',
            'realhomesAgentButton'           => '1',
            'realhomesAgentCardButton'       => '1',
            'realhomesCardButton'            => '1',
            'realhomesDashboardTab'          => '1',
            'realhomesDisableNativeMessages' => '1',
            'learnPressIntegration'         => '0',
            'learnPressGroupChat'           => '0',
            'learnPressProfileTab'          => '0',
            'learnPressInstructorPMButton'  => '0',
            'tutorLmsIntegration'           => '0',
            'tutorLmsMessageButton'         => '0',
            'tutorLmsInstructorPMButton'    => '0',
            'tutorLmsStudentPMButton'       => '0',
            'tutorLmsGroupChat'             => '0',
            'tutorLmsDashboardTab'          => '0',
            'learnDashIntegration'          => '0',
            'learnDashMessageButton'        => '1',
            'learnDashCourseGroupChat'      => '0',
            'learnDashGroupChat'            => '0',
            'learnDashInstructorRoleProfileButton' => '0',
            'masterStudyIntegration'         => '0',
            'masterStudyMessageButton'       => '0',
            'masterStudyInstructorPMButton'  => '0',
            'masterStudyStudentPMButton'     => '0',
            'masterStudyGroupChat'           => '0',
            'masterStudyAccountTab'          => '0',
            'masterStudyDisableNativeMessages' => '0',
            'redirectUnlogged'              => '0',
            'wpJobManagerIntegration'       => '0',
            'pinnedMessages'                => '0',
            'privateReplies'                => '0',
            'enableForwardMessages'         => '0',
            'forwardMessagesAttribution'    => '0',
            'openAiApiKey'                  => '',
            'anthropicApiKey'               => '',
            'geminiApiKey'                  => '',
            'aiBadge'                       => '0',
            'aiDisclosureLine'              => '0',
            'aiDisclosureText'              => '',
            'aiFailureEmails'               => '1',
            'aiFailureEmailsTo'             => '',
            'aiFailureGroupNotice'          => '1',
            'aiLateRetry'                   => '0',
            'aiMonthlyCap'                  => '',
            'aiAccountCaps'                 => array(),
            'voiceTranscription'            => '0',
            'voiceTranscriptionAuto'        => '0',
            'voiceTranscriptionProvider'    => 'openai',
            'voiceTranscriptionLanguage'    => '',
            'voiceTranscriptionModel'       => self::TRANSCRIPTION_MODEL,
            'voiceTranscriptionPrompt'      => '',

            'voiceMessagesMaxDuration'      => 0,
            'voiceMessagesAutoDelete'       => 0,
            'voiceMessagesAutoDeleteMode'   => 'complete',
            'restrictVoiceMessages'         => [],

            'videoMessagesShape'            => 'round',
            'videoMessagesMaxDuration'      => 60,
            'videoMessagesAutoDelete'       => 0,
            'videoMessagesAutoDeleteMode'   => 'complete',
            'restrictVideoMessages'         => [],

            'deleteOldMessages'             => 0,
            'keepEmptiedThreads'            => '0',
            'suggestedConversations'        => [],

            'messagesPremoderation'         => '0',
            'messagesPremoderationRolesNewConv'    => [],
            'messagesPremoderationRolesReplies'    => [],
            'messagesModerateFirstTimeSenders'     => '0',
            'messagesModerationNotificationEmails' => '',

            'aiModerationProvider'          => 'openai',
            'aiModerationEnabled'           => '0',
            'aiModerationAction'            => 'flag',
            'aiModerationImages'            => '0',
            'aiModerationLocked'            => '1',
            'aiModerationCategories'        => ['hate', 'harassment', 'sexual', 'violence', 'self-harm', 'illicit'],
            'aiModerationSiteContext'       => '',
            'aiModerationCustomRules'       => '',
            'aiModerationContextMessages'   => '0',
            'aiModerationThreshold'         => '0.5',
            'aiModerationBypassRoles'       => [],

            'aiTranslationEnabled'          => '0',
            'aiTranslationLanguages'        => [],
            'aiTranslationDefaultOn'        => '0',
            'aiTranslationPrivate'          => '1',
            'aiTranslationGroups'           => '1',
            'aiTranslationChatRooms'        => '1',
            'aiTranslationBots'             => '1',
            'aiTranslationRoles'            => [],
            'invisibleModeRoles'            => [],
            'autoAwayMinutes'               => 0,
            'autoAwayMembers'               => '0',

            'miniWidgetsOrder'              => [],
            'rememberLastTab'               => '0',
            'sidePanelTabsOrder'            => [],
            'mobileTabsOrder'               => [],
            'customTabs'                    => [],
            'tabLabels'                     => []
        );

        $this->settings = $this->get_effective_settings( ! is_admin() && current_user_can( 'manage_options') );

        if( ! empty( $this->settings['emailCustomHtml'] ) ){
            $existing = get_option( 'better-messages-email-custom-html', '' );
            if( empty( $existing ) ){
                update_option( 'better-messages-email-custom-html', $this->settings['emailCustomHtml'], false );
            }
            $this->settings['emailCustomHtml'] = '';
        }
    }

    public function get_stored_settings()
    {
        return $this->parse_settings( get_option( 'bp-better-chat-settings', array() ) );
    }

    public function get_effective_settings( $admin_search = false )
    {
        $args = get_option( 'bp-better-chat-settings', array() );

        if ( ! Better_Messages()->functions->can_use_premium_code_premium_only() ) {
            $args['mechanism'] = 'ajax';
            $args['miniChatsEnable'] = '0';
            $args['combinedChatsEnable'] = '0';
            $args['messagesStatus'] = '0';
            $args['messagesStatusList'] = '0';
            $args['messagesStatusDetailed'] = '0';
            $args['miniThreadsEnable'] = '0';
            $args['videoCalls'] = '0';
            $args['audioCalls'] = '0';
            $args['encryptionEnabled'] = '0';
            $args['encryptionLocal'] = '0';
            $args['e2eEncryption'] = '0';
            $args['e2eDefault'] = '0';
            $args['e2eForceSend'] = '0';
            $args['e2eAllowGuests'] = '0';
            $args['userStatuses'] = '0';
            $args['autoAwayMinutes'] = 0;
        }

        if ( (int) ( $args['autoAwayMinutes'] ?? 0 ) > 0 && ! function_exists( 'Poly_Community' ) ) {
            $args['userStatuses'] = '1';
        }

        if( Better_Messages()->functions->can_use_premium_code_premium_only() ){
            $args['mechanism'] = 'websocket';
            $args['encryptionEnabled'] = '1';
        }

        if( $admin_search ){
            $args['disableUsersSearch'] = '0';
        }

        if( isset($args['disableUsersSearch']) && $args['disableUsersSearch'] === '1' ){
            $args['searchAllUsers'] = '0';
            $args['enableUsersSuggestions'] = '0';
        }

        if( ! isset($args['messagesViewer']) || $args['messagesViewer'] === '0' ){
            $args['allowReports'] = '0';
        }

        return $this->parse_settings( $args );
    }

    public function default_settings()
    {
        return $this->defaults;
    }

    private function parse_settings( $args )
    {
        $settings = wp_parse_args( Better_Messages_Bad_Words::upgrade_settings( $args ), $this->defaults );

        foreach ( array( 'miniWidgetsOrder', 'sidePanelTabsOrder', 'mobileTabsOrder' ) as $tabs_order_key ) {
            $settings[ $tabs_order_key ] = $this->with_conversations_tab( $settings[ $tabs_order_key ] );
        }

        if ( is_array( $settings['callReactionsList'] ) && ! empty( $settings['callReactionsList'] ) && empty( self::sanitize_call_reactions( $settings['callReactionsList'] ) ) ) {
            $settings['callReactionsList'] = self::default_call_reactions();
        }

        if ( self::transcription_model_stops( $settings['voiceTranscriptionModel'] ) ) {
            $settings['voiceTranscriptionModel'] = self::TRANSCRIPTION_MODEL;
        }

        $previous_email_colors = array(
            'emailPrimaryColor'    => array( '#21759b', '' ),
            'emailBackgroundColor' => array( '#f6f6f6', '#f4f4f5' ),
            'emailTextColor'       => array( '#333333', '#18181b' ),
        );

        foreach ( $previous_email_colors as $email_color_key => $email_color_swap ) {
            if ( is_string( $settings[ $email_color_key ] ) && strtolower( $settings[ $email_color_key ] ) === $email_color_swap[0] ) {
                $settings[ $email_color_key ] = $email_color_swap[1];
            }
        }

        return $settings;
    }

    public static function transcription_model_stops( $model )
    {
        return is_string( $model ) && preg_match( self::STOPPING_TRANSCRIPTION_MODELS, $model ) === 1;
    }

    public function with_conversations_tab( $order )
    {
        if ( ! is_array( $order ) || empty( $order ) ) {
            return $order;
        }

        foreach ( $order as $tab_id ) {
            if ( ! is_string( $tab_id ) ) {
                continue;
            }

            if ( $tab_id === 'conversations' || str_ends_with( $tab_id, '-conversations' ) ) {
                return $order;
            }
        }

        array_unshift( $order, 'conversations' );

        return $order;
    }

    public function get_email_custom_html()
    {
        return get_option( 'better-messages-email-custom-html', '' );
    }

    public function setup_actions()
    {
        add_action( 'admin_menu', array( $this, 'settings_page' ) );
        add_action( 'admin_menu', array( $this, 'old_pages' ), 100 );
        add_action( 'network_admin_menu', array( $this, 'old_pages' ), 100 );
    }

    public function old_pages()
    {
        foreach ( self::OLD_PAGES as $old => $new ) {
            if ( is_network_admin() && ( ! class_exists( 'Better_Messages_License_Admin' ) || ! in_array( $new, Better_Messages_License_Admin::PAGES, true ) ) ) {
                continue;
            }

            $hook = add_submenu_page( '', '', '', 'read', $old, '__return_null' );

            if ( $hook ) {
                add_action( 'load-' . $hook, array( $this, 'leave_old_page' ) );
            }
        }
    }

    public function leave_old_page()
    {
        $old = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

        if ( ! isset( self::OLD_PAGES[ $old ] ) ) {
            return;
        }

        $args         = wp_unslash( $_GET );
        $args['page'] = self::OLD_PAGES[ $old ];

        wp_safe_redirect( add_query_arg( urlencode_deep( $args ), self_admin_url( 'admin.php' ) ) );
        exit;
    }

    public function settings_page()
    {
        $administration_menu_title = _x('Administration', 'WP Admin', 'bp-better-messages');
        $plugin_menu_title = _x( 'Better Messages', 'WP Admin', 'bp-better-messages' );

        $notifications_count = 0;

        if( function_exists( 'Better_Messages_Rest_Api_Admin' ) ){
            $reports_count = (int) Better_Messages_Rest_Api_Admin()->get_reported_count();
        } else if( class_exists('Better_Messages_User_Reports') ){
            $reports_count = (int) Better_Messages_User_Reports::instance()->get_reported_messages_count();
        } else {
            $reports_count = 0;
        }

        if( $reports_count > 0 ){
            $notifications_count += $reports_count;
        }

        $pending_count = Better_Messages()->functions->get_pending_messages_count();

        if( $pending_count > 0 ){
            $notifications_count += $pending_count;
        }

        if( $notifications_count > 0 ){
            $administration_menu_title .= " <span class='awaiting-mod count-{$notifications_count} bm-reports-count'>{$notifications_count}</span>";
            $plugin_menu_title .= " <span class='awaiting-mod count-{$notifications_count} bm-reports-count'>{$notifications_count}</span>";
        }


        add_menu_page(
            __( 'Better Messages' ),
            $plugin_menu_title,
            'manage_options',
            'better-messages',
            array( $this, 'settings_page_new_html' ),
            'dashicons-format-chat'
        );

        add_submenu_page(
            'better-messages',
            _x( 'Settings', 'WP Admin', 'bp-better-messages' ),
            _x( 'Settings', 'WP Admin', 'bp-better-messages' ),
            'manage_options',
            'better-messages',
            array( $this, 'settings_page_new_html' ),
            0
        );

        $administration_cap = 'bm_can_administrate';

        if( ! current_user_can('bm_can_administrate') && current_user_can('bm_can_bulk_message') ){
            $administration_cap = 'bm_can_bulk_message';
        }

        add_submenu_page(
            'better-messages',
            _x( 'Administration', 'WP Admin', 'bp-better-messages' ),
            $administration_menu_title,
            $administration_cap,
            'better-messages-viewer',
            array($this, 'viewer_page_new_html'),
            2
        );

        add_submenu_page(
            'better-messages',
            _x( 'Chat Rooms', 'WP Admin', 'bp-better-messages' ),
            _x( 'Chat Rooms', 'WP Admin', 'bp-better-messages' ),
            'manage_options',
            'better-messages-chat-rooms',
            array( $this, 'chat_rooms_page_html' ),
            3
        );

        add_submenu_page(
            'better-messages',
            _x( 'AI Chat Bots', 'WP Admin', 'bp-better-messages' ),
            _x( 'AI Chat Bots', 'WP Admin', 'bp-better-messages' ),
            'manage_options',
            'better-messages-ai',
            array( $this, 'ai_bots_page_new_html' ),
            4
        );

    }

    private function bp_unread_email_url() {
        if ( ! function_exists( 'bp_get_email_post_type' ) || ! function_exists( 'bp_get_email_tax_type' ) || ( function_exists( 'bp_is_root_blog' ) && ! bp_is_root_blog() ) ) {
            return '';
        }

        $ids = get_posts( array(
            'post_type'        => bp_get_email_post_type(),
            'post_status'      => 'publish',
            'posts_per_page'   => 1,
            'fields'           => 'ids',
            'suppress_filters' => true,
            'tax_query'        => array( array(
                'taxonomy' => bp_get_email_tax_type(),
                'field'    => 'slug',
                'terms'    => 'messages-unread-group',
            ) ),
        ) );

        $url = empty( $ids ) ? '' : get_edit_post_link( (int) $ids[0], 'raw' );

        return is_string( $url ) ? $url : '';
    }

    public function settings_page_new_html()
    {
        wp_enqueue_media();

        $all_roles = get_editable_roles();
        $roles = array();
        foreach ( $all_roles as $role_key => $role_data ) {
            if ( $role_key === 'administrator' ) continue;
            $roles[] = array(
                'key'  => $role_key,
                'name' => translate_user_role( $role_data['name'] ),
            );
        }
        $wp_roles = $roles;

        $roles[] = array( 'key' => 'bm-guest', 'name' => _x( 'Guests', 'Settings page', 'bp-better-messages' ) );

        $all_roles_list = array();
        foreach ( $all_roles as $role_key => $role_data ) {
            $all_roles_list[] = array(
                'key'  => $role_key,
                'name' => translate_user_role( $role_data['name'] ),
            );
        }
        $all_roles_list[] = array( 'key' => 'bm-guest', 'name' => _x( 'Guests', 'Settings page', 'bp-better-messages' ) );
        $all_roles_list[] = array( 'key' => 'bm-bot', 'name' => _x( 'AI Chat Bots', 'Settings page', 'bp-better-messages' ) );

        $pages_list = get_pages( array( 'sort_column' => 'post_title', 'sort_order' => 'ASC' ) );
        $pages = array();
        if ( ! empty( $pages_list ) ) {
            foreach ( $pages_list as $page ) {
                $pages[] = array(
                    'id'    => $page->ID,
                    'title' => $page->post_title,
                    'url'   => get_permalink( $page->ID ),
                );
            }
        }

        $is_premium = better_messages_is_websocket_build();
        $can_use_premium = Better_Messages()->functions->can_use_premium_code();
        $websocket_allowed = Better_Messages()->functions->can_use_premium_code_premium_only();

        $license_url = admin_url('admin.php?page=better-messages-pricing');
        $account_url = admin_url('admin.php?page=better-messages-account');

        $license_product = Better_Messages_License::instance()->product();
        $trial_offer = $license_product ? $license_product->trial_offer() : null;
        $is_trial_utilized = null === $trial_offer;
        $trial_url = ( null !== $trial_offer && ! $can_use_premium ) ? $trial_offer['url'] : '';
        $trial_days = null !== $trial_offer ? (int) $trial_offer['days'] : 0;

        if ( ! Better_Messages_License_Admin::instance()->can_change_license() ) {
            $license_url = 'https://www.better-messages.com/pricing/';
            $account_url = '';
            $trial_url   = '';
        }

        $has_websocket_class = class_exists('Better_Messages_WebSocket');
        $download_url = ( $can_use_premium && ! $is_premium ) ? Better_Messages_License::ACCOUNT_URL : '';
        $reconnect_url = ( $is_premium && ! $can_use_premium ) ? $account_url : '';

        $site_id = $has_websocket_class ? Better_Messages_WebSocket()->site_id : '';

        $license_check = array();

        if ( $can_use_premium && $has_websocket_class ) {
            $license_check = array(
                'domain' => Better_Messages()->functions->clean_site_url( Better_Messages_License::instance()->url() ),
            );
        }


        $has_buddypress  = class_exists('BuddyPress');
        $has_buddyboss   = defined('BP_PLATFORM_VERSION');
        $has_buddyboss_theme = $has_buddyboss && function_exists( 'get_template' ) && get_template() === 'buddyboss-theme';
        $bb_rl_enabled_opt = $has_buddyboss ? get_option( 'bb_rl_enabled' ) : null;
        $has_readylaunch   = $has_buddyboss && ( $bb_rl_enabled_opt === '1' || $bb_rl_enabled_opt === 1 || $bb_rl_enabled_opt === true );
        $has_um          = defined('ultimatemember_version');
        $has_asgaros     = class_exists('AsgarosForum');
        $has_woocommerce = class_exists('WooCommerce');
        $has_suredash    = defined('SUREDASHBOARD_VER');
        $has_fluent_community = defined('FLUENT_COMMUNITY_PLUGIN_VERSION');
        $has_userswp     = defined('USERSWP_VERSION');
        $has_profile_grid = defined('PROGRID_PLUGIN_VERSION');
        $has_wp_user_manager = class_exists('WP_User_Manager');
        $has_dokan       = class_exists('WeDevs_Dokan');
        $has_wc_vendors  = class_exists('WCV_Vendors');
        $has_wcfm        = class_exists('WCFM');
        $has_multivendorx = defined('MVX_PLUGIN_VERSION')
            || ( defined('MULTIVENDORX_PLUGIN_VERSION') && version_compare( MULTIVENDORX_PLUGIN_VERSION, '5.0.0', '>=' ) );
        $has_hivepress   = function_exists('hivepress');
        $has_directorist = defined('ATBDP_VERSION');
        $has_classified_listing = defined('RTCL_VERSION') || function_exists('rtcl');
        $has_geodirectory = defined('GEODIRECTORY_VERSION');
        $has_wp_job_manager = class_exists('WP_Job_Manager');
        $has_motors = defined('STM_LISTINGS_V');
        $has_houzez = defined('HOUZEZ_THEME_VERSION');
        $has_realhomes = defined('RH_TEXT_DOMAIN');
        $has_bbpress     = class_exists('bbPress');
        $has_jetengine   = function_exists('jet_engine');
        $has_learnpress  = class_exists('LearnPress');
        $has_tutorlms    = defined('TUTOR_VERSION');
        $has_learndash   = defined('LEARNDASH_VERSION');
        $has_learndash_instructor_role = defined('INSTRUCTOR_ROLE_PLUGIN_VERSION');
        $has_masterstudy = defined('STM_LMS_VERSION');
        $has_friends     = Better_Messages()->functions->is_friends_active();
        $has_peepso      = class_exists('PeepSo');
        $poly_sources    = class_exists( 'Better_Messages_Poly_Community', false ) ? Better_Messages_Poly_Community::widget_sources() : null;

        $has_bp_friends  = function_exists('friends_check_friendship');
        $has_bp_groups   = function_exists('bm_bp_is_active') && bm_bp_is_active('groups');

        $has_peepso_friends = class_exists('PeepSoFriendsPlugin');
        $has_peepso_groups  = class_exists('PeepSoGroupsPlugin') || class_exists('PeepSoGroup');

        $has_um_friends    = class_exists('UM_Friends_API');
        $has_um_groups     = class_exists('UM_Groups');
        $has_um_followers  = class_exists('UM_Followers_API');

        $has_buddyboss_app = function_exists('bbapp_send_push_notification');

        $cron_status    = Better_Messages_Worker()->status();
        $cron_jobs_late = false;
        foreach ( $cron_status as $cron_entry ) {
            if ( $cron_entry['is_late'] ) {
                $cron_jobs_late = true;
            }
        }

        global $wpdb;
        $db_info = array();
        if ( class_exists( 'Better_Messages_Rest_Api_DB_Migrate' ) ) {
            $tables = apply_filters( 'better_messages_tables_list', Better_Messages_Rest_Api_DB_Migrate()->get_tables() );
            foreach ( $tables as $table ) {
                $entry = array( 'name' => $table, 'exists' => false );
                $query = $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) );
                if ( $wpdb->get_var( $query ) === $table ) {
                    $entry['exists'] = true;
                    $table_info = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS WHERE NAME LIKE %s;', $table ) );
                    if ( $table_info && isset( $table_info->Collation ) ) {
                        $entry['collation'] = $table_info->Collation;
                    }
                }
                $db_info[] = $entry;
            }
        }

        $last_sync_raw = get_option( 'bm_sync_user_roles_index_finish', false );
        $last_sync = $last_sync_raw ? wp_date( 'd-m-Y H:i', $last_sync_raw ) : '-';
        $next_sync_raw = Better_Messages_Worker()->next_run( 'better_messages_sync_user_index_weekly' );
        $next_sync = $next_sync_raw ? wp_date( 'd-m-Y H:i', $next_sync_raw ) : '-';

        $mycred_point_types = array();
        if ( function_exists( 'mycred_get_types' ) ) {
            $mc_types = mycred_get_types();
            foreach ( $mc_types as $type_id => $label ) {
                $mycred_point_types[] = array(
                    'slug' => $type_id,
                    'name' => $label,
                );
            }
        }

        $gamipress_point_types = array();
        if ( function_exists( 'gamipress_get_points_types' ) ) {
            $gp_types = gamipress_get_points_types();
            foreach ( $gp_types as $slug => $pt ) {
                $gamipress_point_types[] = array(
                    'slug' => $slug,
                    'name' => isset( $pt['singular_name'] ) ? $pt['singular_name'] : $slug,
                );
            }
        }

        $emoji_sets = array();
        if ( class_exists( 'Better_Messages_Emojis' ) ) {
            $emoji_sets = Better_Messages_Emojis()->emoji_sets;
        }

        $resolve_support_user = function( $user_id ){
            $user_id = (int) $user_id;
            if ( $user_id <= 0 || ! Better_Messages()->functions->is_user_exists( $user_id ) ) {
                return null;
            }
            $user = Better_Messages()->functions->rest_user_item( $user_id );
            return array(
                'value'  => $user['user_id'],
                'label'  => $user['name'],
                'avatar' => $user['avatar'],
            );
        };

        $woocommerce_product_support_user      = $resolve_support_user( $this->settings['wooCommerceProductSupportUser'] );
        $woocommerce_order_support_user        = $resolve_support_user( $this->settings['wooCommerceOrderSupportUser'] );
        $woocommerce_pre_purchase_support_user = $resolve_support_user( $this->settings['wooCommercePrePurchaseSupportUser'] );

        $ai_bots_count = 0;
        if ( post_type_exists( 'bm-ai-chat-bot' ) ) {
            $counts = (array) wp_count_posts( 'bm-ai-chat-bot' );
            $ai_bots_count = isset( $counts['publish'] ) ? (int) $counts['publish'] : 0;
        }

        $chat_rooms_count = 0;
        if ( post_type_exists( 'bpbm-chat' ) ) {
            $counts = (array) wp_count_posts( 'bpbm-chat' );
            $chat_rooms_count = isset( $counts['publish'] ) ? (int) $counts['publish'] : 0;
        }

        $settings_for_frontend = $this->settings;
        $settings_for_frontend['emailCustomHtml'] = $this->get_email_custom_html();

        $settings_for_frontend = array_merge( $settings_for_frontend, $this->video_effects_settings(), $this->recording_settings() );

        $storage_data = null;

        if ( class_exists( 'Better_Messages_Storage_Admin' ) ) {
            $settings_for_frontend['storageGroups'] = Better_Messages_Storage()->routes();
            $storage_data = array(
                'groups' => Better_Messages_Storage_Admin()->groups_status(),
                'guides' => array(
                    'r2'    => 'https://www.better-messages.com/docs/cloud-storage/cloudflare-r2/',
                    'bunny' => 'https://www.better-messages.com/docs/cloud-storage/bunny-net/',
                    's3'    => 'https://www.better-messages.com/docs/cloud-storage/s3-compatible/',
                ),
            );
        }

        $settings_data = array(
            'storage'            => $storage_data,
            'recording'          => $this->recording_init_data(),
            'tabOffers'          => Better_Messages_Offers()->admin_offers(),
            'settings'           => $settings_for_frontend,
            'roles'              => $roles,
            'allRoles'           => $all_roles_list,
            'wpRoles'            => $wp_roles,
            'pages'              => $pages,
            'isPremium'          => $is_premium,
            'canUsePremiumCode'  => $can_use_premium,
            'pluginUrl'          => Better_Messages()->url,
            'websocketAllowed'   => $websocket_allowed,
            'licenseUrl'         => $license_url,
            'accountUrl'         => $account_url,
            'isTrialUtilized'    => $is_trial_utilized,
            'trialUrl'           => $trial_url,
            'trialDays'          => $trial_days,
            'hasWebSocketClass'  => $has_websocket_class,
            'downloadUrl'        => $download_url,
            'reconnectUrl'       => $reconnect_url,
            'siteId'             => $site_id,
            'licenseCheck'       => $license_check,
            'design'             => Better_Messages_Design::instance()->get_init_data(),
            'isSsl'              => is_ssl() || defined('BM_DEV'),
            'postQuantum'        => get_option( 'better_messages_e2e_post_quantum', 'new' ),
            'groupCallLimits'    => class_exists( 'Better_Messages_Calls_Limits' ) && Better_Messages_Calls_Limits::offered(),
            'lockedMessages'     => null !== Better_Messages_Locked()->wallet(),
            'hasBuddyPress'      => $has_buddypress,
            'bpUnreadEmailUrl'   => $has_buddypress ? $this->bp_unread_email_url() : '',
            'hasBuddyBoss'       => $has_buddyboss,
            'hasBuddyBossTheme'  => $has_buddyboss_theme,
            'hasReadyLaunch'     => $has_readylaunch,
            'hasUltimateMember'  => $has_um,
            'hasAsgarosForum'    => $has_asgaros,
            'hasWooCommerce'     => $has_woocommerce,
            'hasSureDash'        => $has_suredash,
            'hasFluentCommunity' => $has_fluent_community,
            'hasUsersWP'         => $has_userswp,
            'hasProfileGrid'     => $has_profile_grid,
            'hasPgMessages'      => $has_profile_grid && class_exists( 'Better_Messages_Profile_Grid' ) && Better_Messages_Profile_Grid::has_own_messages(),
            'hasPgFriends'       => class_exists( 'Better_Messages_Profile_Grid_Friends' ) && Better_Messages_Profile_Grid_Friends::is_available(),
            'hasWpUserManager'   => $has_wp_user_manager,
            'profilePlugin'      => Better_Messages_Profiles()->profile_plugin(),
            'profileLocation'    => Better_Messages_Get_Started()->profile_location(),
            'hasPeepSo'          => $has_peepso,
            'hasDokan'           => $has_dokan,
            'hasWcVendors'       => $has_wc_vendors,
            'hasWcfm'            => $has_wcfm,
            'hasMultiVendorX'    => $has_multivendorx,
            'hasHivePress'       => $has_hivepress,
            'hasDirectorist'     => $has_directorist,
            'hasClassifiedListing' => $has_classified_listing,
            'hasGeoDirectory'    => $has_geodirectory,
            'hasWpJobManager'    => $has_wp_job_manager,
            'hasMotors'          => $has_motors,
            'hasHouzez'          => $has_houzez,
            'hasRealHomes'       => $has_realhomes,
            'hasBbPress'         => $has_bbpress,
            'hasJetEngine'       => $has_jetengine,
            'hasLearnPress'      => $has_learnpress,
            'hasTutorLMS'        => $has_tutorlms,
            'bookingPlugins'     => $this->booking_plugins_for_settings(),
            'bookingsHasPage'    => class_exists( 'Better_Messages_Bookings' ) && '' !== Better_Messages_Bookings::instance()->page_url(),
            'bookingsSupportUserData' => $resolve_support_user( $this->settings['bookingsSupportUser'] ?? 0 ),
            'hasLearnDash'       => $has_learndash,
            'hasLearnDashInstructorRole' => $has_learndash_instructor_role,
            'hasMasterStudy'     => $has_masterstudy,
            'hasFriends'         => $has_friends,
            'hasVoiceMessages'   => Better_Messages()->functions->voice_messages_addon_usable(),
            'voiceAddon'         => class_exists( 'Better_Messages_License_Admin' ) ? Better_Messages_License_Admin::instance()->voice_addon() : null,
            'translationLanguages' => class_exists('Better_Messages_AI') ? Better_Messages_AI::instance()->get_all_translation_languages() : array(),
            'giphyError'         => function_exists( 'wordplus_pickers' ) && wordplus_pickers() ? wordplus_pickers()->gif_key_error( 'giphy' ) : get_option( 'better_messages_gifs_giphy_error', get_option( 'bp_better_messages_giphy_error', false ) ),
            'klipyError'         => function_exists( 'wordplus_pickers' ) && wordplus_pickers() ? wordplus_pickers()->gif_key_error( 'klipy' ) : get_option( 'better_messages_gifs_klipy_error', false ),
            'gifProviders'       => class_exists( 'Better_Messages_Gif_Provider_Factory' ) ? Better_Messages_Gif_Provider_Factory::get_providers_info() : array(),
            'stipopError'        => get_option( 'bp_better_messages_stipop_error', false ),
            'stickerManifestUrl' => class_exists( 'Better_Messages_Stickers_Manager' ) ? Better_Messages_Stickers_Manager::instance()->get_manifest_url_for_current_locale() : '',
            'siteLocales'        => array_values( array_unique( array_merge( array( get_locale() ), function_exists( 'get_available_languages' ) ? get_available_languages() : array() ) ) ),
            'ffmpegInstalled'    => class_exists('Better_Messages_Files') && Better_Messages_Files::is_ffmpeg_installed(),
            'cronJobsLate'       => $cron_jobs_late,
            'pluginVersion'      => Better_Messages()->version,
            'detectedServer'     => class_exists('Better_Messages_Files') ? Better_Messages_Files::detect_server_capabilities() : array( 'server' => 'unknown', 'available' => array( 'php' ) ),
            'uploadsPath'        => trailingslashit( wp_upload_dir()['basedir'] ),
            'adminUrl'           => admin_url(),
            'spamRuleTables'     => Better_Messages()->anti_spam->rule_tables(),
            'spamMonitorReport'  => Better_Messages_Anti_Spam_Admin()->monitor_report(),
            'fileFormats'        => array_diff_key( wp_get_ext_types(), array( 'code' => true ) ),
            'currentUserEmail'   => wp_get_current_user()->user_email,
            'phpVersionOk'       => class_exists( 'Better_Messages_AI' ) && Better_Messages_AI::available(),
            'aiStatus'           => class_exists( 'Better_Messages_AI' ) ? Better_Messages_AI::status() : array( 'available' => false, 'message' => '' ),
            'aiKeys'             => (object) ( class_exists( 'Better_Messages_AI_Provider_Factory' ) ? Better_Messages_AI_Provider_Factory::present_keys() : array() ),
            'aiPrices'           => function_exists( 'wordplus_ai' ) && wordplus_ai() ? wordplus_ai()->prices()->state() : null,
            'aiSpending'         => isset( Better_Messages()->ai ) && ! empty( Better_Messages()->ai->caps ) ? Better_Messages()->ai->caps->state() : null,
            'aiMoreProviders'    => class_exists( 'Better_Messages_AI_Provider_Factory' ) ? array_values( array_map( function ( $provider ) {
                if ( 'fixed' !== $provider['address'] ) {
                    $provider['endpoint'] = Better_Messages_AI_Provider_Factory::present_endpoint( $provider['id'] );
                }

                return $provider;
            }, array_filter( Better_Messages_AI_Provider_Factory::get_providers_info(), function ( $provider ) {
                return ! empty( $provider['compatible'] );
            } ) ) ) : array(),
            'aiProviderLogos'    => function_exists( 'wordplus_ai' ) && wordplus_ai() && method_exists( wordplus_ai(), 'logo' ) ? array(
                'openai'    => (string) wordplus_ai()->logo( 'openai' ),
                'anthropic' => (string) wordplus_ai()->logo( 'anthropic' ),
                'gemini'    => (string) wordplus_ai()->logo( 'gemini' ),
            ) : array(),
            'hasBpFriends'       => $has_bp_friends,
            'hasBpGroups'        => $has_bp_groups,
            'hasPeepSoFriends'   => $has_peepso_friends,
            'hasPeepSoGroups'    => $has_peepso_groups,
            'hasUmFriends'       => $has_um_friends,
            'hasUmGroups'        => $has_um_groups,
            'hasUmFollowers'     => $has_um_followers,
            'hasFcSpaces'        => $has_fluent_community,
            'hasFcCourses'       => $has_fluent_community && class_exists( 'FluentCommunity\\Modules\\Course\\Model\\Course' ),
            'hasPolyCommunity'   => null !== $poly_sources,
            'hasPolyFriends'     => ! empty( $poly_sources['friends'] ),
            'hasPolySpaces'      => ! empty( $poly_sources['spaces'] ),
            'polyFriendsLabel'   => isset( $poly_sources['friendsLabel'] ) ? (string) $poly_sources['friendsLabel'] : '',
            'polyAutoAway'       => null !== $poly_sources && method_exists( 'Better_Messages_Poly_Community', 'auto_away' ) ? Better_Messages_Poly_Community::auto_away() : null,
            'chatRoomsUrl'       => admin_url( 'admin.php?page=better-messages-chat-rooms' ),
            'hasBuddyBossApp'    => $has_buddyboss_app,
            'siteIconUrl'        => (string) get_site_icon_url( 64 ),
            'siteTitle'          => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
            'pushPreview'        => array(
                'name'     => Better_Messages()->functions->get_plain_name( get_current_user_id() ),
                'avatar'   => htmlspecialchars_decode( Better_Messages()->functions->get_rest_avatar( get_current_user_id() ) ),
                'siteIcon' => Better_Messages()->push_content->site_icon(),
                'host'     => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
            ),
            'pushEncryption'     => Better_Messages()->push_content->rest_encryption(),
            'hasOneSignal'       => defined('ONESIGNAL_PLUGIN_URL') || defined('ONESIGNAL_VERSION_V3') || class_exists('OneSignal'),
            'hasProgressify'     => class_exists('DaftPlug\Progressify\Plugin') || defined('PROGRESSIFY_VERSION'),
            'hasFluentNotify'    => class_exists( 'Better_Messages_Fluent_Notify' ) && Better_Messages_Fluent_Notify::is_configured(),
            'hasBuddyBossPush'   => function_exists('bb_onesignal_app_is_connected') && bb_onesignal_app_is_connected(),
            'hasThirdPartyPush'  => apply_filters('better_messages_3rd_party_push_active', false),
            'myMessagesUrl'      => do_shortcode('[better_messages_my_messages_url]'),
            'docsUrl'            => 'https://www.wordplus.org',
            'openaiError'        => get_option( 'better_messages_openai_error', false ),
            'cronStatus'         => $cron_status,
            'dbInfo'             => $db_info,
            'utf8mb4Supported'   => $wpdb->has_cap( 'utf8mb4' ),
            'dbVersion'          => Better_Messages_Rest_Api_DB_Migrate()->get_target_db_version(),
            'installedDbVersion' => Better_Messages_Rest_Api_DB_Migrate()->get_installed_db_version(),
            'localDbGeneration'  => (int) get_option( 'bm_local_db_generation', 1 ),
            'lastSync'           => $last_sync,
            'nextSync'           => $next_sync,
            'hasMyCred'          => class_exists( 'myCRED_Core' ),
            'myCredPointTypes'   => $mycred_point_types,
            'hasGamiPress'       => function_exists( 'gamipress_get_points_types' ),
            'pointsProviders'    => class_exists( 'Better_Messages_Points' ) ? array_values( array_map( function ( $provider ) {
                return [ 'id' => $provider->get_provider_id(), 'name' => $provider->get_provider_name(),
                    'available' => (bool) $provider->is_available(), 'editor' => Better_Messages_Points_Agreements::editor( $provider ) ];
            }, array_filter( Better_Messages_Points::providers(), function ( $provider ) {
                return $provider instanceof Better_Messages_Points_External_Provider;
            } ) ) ) : [],
            'gamiPressPointTypes' => $gamipress_point_types,
            'emojiSets'          => $emoji_sets,
            'wasmUrls'           => array(
                array( 'name' => 'libheif', 'url' => class_exists('Better_Messages_Files') ? Better_Messages_Files::get_libheif_wasm_url() : '' ),
                array( 'name' => 'ffmpeg', 'url' => class_exists('Better_Messages_Files') && Better_Messages_Files::get_ffmpeg_wasm_url() ? Better_Messages_Files::get_ffmpeg_wasm_url() . 'ffmpeg-core.wasm' : false ),
            ),
            'ffmpegSize'         => class_exists('Better_Messages_Files') ? Better_Messages_Files::get_ffmpeg_info()['size'] : '',
            'aiBotsCount'                => $ai_bots_count,
            'chatRoomsCount'             => $chat_rooms_count,
            'getStarted'                 => Better_Messages_Get_Started()->init_data(),
            'wooCommerceProductSupportUserData'     => $woocommerce_product_support_user,
            'wooCommerceOrderSupportUserData'       => $woocommerce_order_support_user,
            'wooCommercePrePurchaseSupportUserData' => $woocommerce_pre_purchase_support_user,
            'emojiCustomization' => get_option( 'bm-emoji-set-2', array() ),
            'emojiSpriteUrls'    => array(
                'apple'    => 'https://cdn.jsdelivr.net/npm/emoji-datasource-apple@14.0.0/img/apple/sheets-256/64.png',
                'twitter'  => 'https://cdn.jsdelivr.net/npm/emoji-datasource-twitter@14.0.0/img/twitter/sheets-256/64.png',
                'google'   => 'https://cdn.jsdelivr.net/npm/emoji-datasource-google@14.0.0/img/google/sheets-256/64.png',
                'facebook' => 'https://cdn.jsdelivr.net/npm/emoji-datasource-facebook@14.0.0/img/facebook/sheets-256/64.png',
            ),
            'emojiDatasetBaseUrl' => Better_Messages_Emojis()->sdk() ? Better_Messages_Emojis()->sdk()->datasets_url() : '',
            'emojiSpriteStatus'  => Better_Messages_Emojis()->getLocalStatus(),
            'currentLocale'         => determine_locale(),
            'contactUrl'         => admin_url( 'admin.php?page=better-messages-contact' ),
            'emailAccentColor'   => Better_Messages()->notifications->email_accent_color(),
        );

        ?>
        <script type="text/javascript">
            window.BM_Settings_Data = <?php echo wp_json_encode( $settings_data, JSON_HEX_TAG ); ?>;
        </script>
        <div id="bm-settings-new"></div>
        <?php
    }

    public function ai_bots_page_new_html()
    {
        wp_enqueue_media();

        $ai_available = class_exists( 'Better_Messages_AI' ) && Better_Messages_AI::available();

        $providers = array();
        if ( $ai_available && class_exists('Better_Messages_AI_Provider_Factory') ) {
            $providers = Better_Messages_AI_Provider_Factory::get_providers_info();
        }

        $voices = array(
            'alloy', 'ash', 'ballad', 'coral', 'echo', 'sage', 'shimmer', 'verse'
        );

        $has_voice_messages = class_exists('BP_Better_Messages_Voice_Messages') && Better_Messages()->functions->voice_messages_addon_licensed();

        $voice_transcription_ready = $ai_available
            && Better_Messages()->ai->is_transcription_configured();

        $image_pricing = array();
        $model_pricing = array();
        $tool_pricing  = array();
        if ( $ai_available ) {
            $image_pricing = Better_Messages()->ai->get_image_pricing();
            $model_pricing = Better_Messages()->ai->get_model_pricing_rules();
            $tool_pricing  = Better_Messages()->ai->get_tool_pricing();
        }

        $data = array(
            'aiStatus'         => class_exists( 'Better_Messages_AI' ) ? Better_Messages_AI::status() : array( 'available' => false, 'message' => '' ),
            'pricesUpdated'    => $ai_available ? wordplus_ai()->catalogue()->updated() : '',
            'providers'        => $providers,
            'voices'           => $voices,
            'hasVoiceMessages' => $has_voice_messages,
            'voiceAddon'       => class_exists( 'Better_Messages_License_Admin' ) ? Better_Messages_License_Admin::instance()->voice_addon() : null,
            'voiceTranscriptionReady' => $voice_transcription_ready,
            'imagePricing'     => $image_pricing,
            'modelPricing'     => $model_pricing,
            'toolPricing'      => $tool_pricing,
            'pluginUrl'        => Better_Messages()->url,
            'pluginVersion'    => Better_Messages()->version,
            'phpVersion'       => phpversion(),
            'settingsUrl'      => add_query_arg( 'page', 'better-messages', admin_url('admin.php') ) . '#/integrations/openai',
            'pointsSystemActive' => class_exists( 'Better_Messages_Points' ) && Better_Messages_Points()->get_provider() !== null,
            'pointsSystemName'   => ( class_exists( 'Better_Messages_Points' ) && Better_Messages_Points()->get_provider() )
                ? Better_Messages_Points()->get_provider()->get_provider_name()
                : '',
            'pointsSystemProvider' => ( class_exists( 'Better_Messages_Points' ) && Better_Messages_Points()->get_provider() )
                ? Better_Messages_Points()->get_provider()->get_provider_id()
                : '',
            'pointsSystemAgreement' => class_exists( 'Better_Messages_Points' ) && Better_Messages_Points()->get_provider() instanceof Better_Messages_Points_Agreement_Provider,
            'roles'              => array_map( function( $role_key, $role_data ) {
                return array( 'key' => $role_key, 'name' => translate_user_role( $role_data['name'] ) );
            }, array_keys( get_editable_roles() ), array_values( get_editable_roles() ) ),
        );

        ?>
        <style>:root { --bm-radius-avatar: <?php echo esc_html( Better_Messages_Design::instance()->avatar_radius_css() ); ?>; }</style>
        <script type="text/javascript">
            window.BM_AI_Bots_Data = <?php echo wp_json_encode( $data, JSON_HEX_TAG ); ?>;
        </script>
        <div id="bm-ai-bots-new"></div>
        <?php
    }

    public function chat_rooms_page_html()
    {
        wp_enqueue_media();

        $roles = get_editable_roles();
        if ( isset( $roles['administrator'] ) ) unset( $roles['administrator'] );

        $roles['bm-guest'] = array(
            'name' => _x( 'Guests', 'Settings page', 'bp-better-messages' )
        );

        $default_settings = Better_Messages()->chats->get_chat_settings( 0 );

        $is_websocket = Better_Messages()->settings['mechanism'] === 'websocket';

        $live_stream = $is_websocket ? $this->live_stream_offer() : null;

        if ( $live_stream && $live_stream['modal'] ) {
            add_thickbox();
            wp_enqueue_script( 'plugin-install' );
        }

        $data = array(
            'pluginUrl'            => Better_Messages()->url,
            'pluginVersion'        => Better_Messages()->version,
            'roles'                => $roles,
            'isWebSocket'          => $is_websocket,
            'defaultSettings'      => $default_settings,
            'groupVideoCallsChats' => ( Better_Messages()->settings['groupCallsChats'] ?? '0' ) === '1',
            'groupAudioCallsChats' => ( Better_Messages()->settings['groupAudioCallsChats'] ?? '0' ) === '1',
            'callsSettingsUrl'     => admin_url( 'admin.php?page=better-messages#/group-calls' ),
            'mentionAllPermission' => Better_Messages()->settings['mentionAllPermission'] ?? 'moderators',
            'groupCallAlerts'      => ( Better_Messages()->settings['groupCallAlerts'] ?? '1' ) === '1',
            'transcriptDownload'   => Better_Messages()->settings['transcriptDownload'] === '1' && Better_Messages_Transcripts()->kind_allowed( 'chat-room' ),
            'liveStream'           => $live_stream,
            'guestChat'            => Better_Messages()->guests->guest_access_enabled(),
            'presenceLeaveDelay'   => Better_Messages_System_Messages()->presence_leave_grace(),
            'pages'                => array_map( function ( $page ) {
                return array( 'id' => (int) $page->ID, 'title' => $page->post_title !== '' ? $page->post_title : '#' . $page->ID );
            }, (array) get_pages( array( 'sort_column' => 'post_title', 'sort_order' => 'ASC' ) ) ),
        );

        ?>
        <style>:root { --bm-radius-avatar: <?php echo esc_html( Better_Messages_Design::instance()->avatar_radius_css() ); ?>; }</style>
        <script type="text/javascript">
            window.BM_Chat_Rooms_Data = <?php echo wp_json_encode( $data, JSON_HEX_TAG ); ?>;
        </script>
        <div id="bm-chat-rooms-new"></div>
        <?php
    }

    private function booking_plugins_for_settings()
    {
        $bookings = class_exists( 'Better_Messages_Bookings' ) && function_exists( 'wordplus_bookings' ) ? wordplus_bookings() : null;

        if ( ! $bookings ) {
            return array();
        }

        $plugins = array();

        foreach ( $bookings->available() as $slug => $name ) {
            $adapter = isset( Better_Messages_Bookings::SETTINGS[ $slug ] ) ? $bookings->adapter( $slug ) : null;

            if ( $adapter ) {
                $plugins[] = array(
                    'slug'        => $slug,
                    'name'        => $name,
                    'setting'     => Better_Messages_Bookings::SETTINGS[ $slug ],
                    'placeholder' => $adapter->placeholder( Better_Messages_Bookings::LINK_CHAT ),
                    'callPlaceholder' => $adapter->placeholder( Better_Messages_Bookings::LINK_CALL ),
                    'meetingPlaceholder' => method_exists( $adapter, 'meeting_placeholder' ) ? $adapter->meeting_placeholder( Better_Messages_Bookings::LINK_CALL ) : '',
                );
            }
        }

        return $plugins;
    }

    private function live_stream_offer()
    {
        $nothing = array( 'action' => '', 'url' => '', 'modal' => false );

        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $installed = false;

        foreach ( get_plugins() as $file => $plugin ) {
            if ( 'wordplus-stream.php' !== basename( $file ) || ! in_array( $plugin['TextDomain'] ?? '', array( 'wordplus-live-stream', 'wordplus-stream' ), true ) ) {
                continue;
            }

            if ( is_plugin_active( $file ) ) {
                return $nothing;
            }

            $installed = true;
        }

        if ( $installed ) {
            if ( ! current_user_can( 'activate_plugins' ) ) {
                return $nothing;
            }

            return array( 'action' => 'activate', 'url' => self_admin_url( 'plugins.php?plugin_status=inactive' ), 'modal' => false );
        }

        if ( ! current_user_can( 'install_plugins' ) ) {
            return array( 'action' => 'get', 'url' => 'https://wordpress.org/plugins/wordplus-live-stream/', 'modal' => false );
        }

        if ( ! is_multisite() && version_compare( get_bloginfo( 'version' ), '6.5', '>=' ) ) {
            return array(
                'action' => 'install',
                'url'    => admin_url( 'plugin-install.php?tab=plugin-information&plugin=wordplus-live-stream&TB_iframe=true&width=772&height=700' ),
                'modal'  => true,
            );
        }

        $installer = 'update.php?action=install-plugin&plugin=wordplus-live-stream';

        return array(
            'action' => 'install',
            'url'    => wp_nonce_url( is_multisite() ? network_admin_url( $installer ) : admin_url( $installer ), 'install-plugin_wordplus-live-stream' ),
            'modal'  => false,
        );
    }

    public function viewer_page_new_html(){
        $can_administrate = current_user_can('bm_can_administrate');
        $messages_enabled = Better_Messages()->moderation->can_review_messages();
        $reports_enabled = $can_administrate && class_exists('Better_Messages_User_Reports');
        $bulk_messaging_enabled = current_user_can('bm_can_bulk_message');

        $data = array(
            'messagesEnabled'      => $messages_enabled,
            'refusedEnabled'       => $messages_enabled && Better_Messages_Refused_Messages()->shown(),
            'reportsEnabled'       => $reports_enabled,
            'guestsEnabled'        => $can_administrate,
            'filesEnabled'         => $can_administrate,
            'canManageFiles'       => current_user_can('manage_options'),
            'bulkMessagingEnabled'  => $bulk_messaging_enabled,
            'callsEnabled'         => class_exists( 'Better_Messages_Calls' ) || class_exists( 'Better_Messages_Calls_Group' ),
            'exportEnabled'        => current_user_can('manage_options'),
            'pluginUrl'            => Better_Messages()->url,
            'pluginVersion'        => Better_Messages()->version,
        );

        ?>
        <script type="text/javascript">
            window.BM_Viewer_Data = <?php echo wp_json_encode( $data, JSON_HEX_TAG ); ?>;
        </script>
        <div id="bm-viewer-new"></div>
        <?php
    }

    public function system_page_html(){
        include $this->path . 'layout-system.php';
    }

    public function moderation_page_html(){
        include $this->path . 'layout-moderation.php';
    }

    public function sanitize_role_list_modes( $modes ) {
        $lists     = Better_Messages()->functions->role_lists();
        $sanitized = array();

        foreach ( (array) $modes as $key => $mode ) {
            if ( is_string( $key ) && isset( $lists[ $key ] ) && in_array( $mode, array( 'restrict', 'allow' ), true ) ) {
                $sanitized[ $key ] = $mode;
            }
        }

        return $sanitized;
    }

    public function sanitize_group_call_limits( $limits ) {
        $sanitized = array();

        foreach ( (array) $limits as $role => $row ) {
            $role = sanitize_text_field( (string) $role );

            if ( $role === '' || ! is_array( $row ) ) {
                continue;
            }

            foreach ( array( 'people', 'length', 'calls', 'minutes' ) as $field ) {
                $sanitized[ $role ][ $field ] = isset( $row[ $field ] ) && is_numeric( $row[ $field ] ) ? max( 0, (int) $row[ $field ] ) : 0;
            }

            if ( $sanitized[ $role ]['people'] === 1 ) {
                $sanitized[ $role ]['people'] = 2;
            }
        }

        return $sanitized;
    }

    const CALL_REACTIONS_MAX = 12;

    public static function default_call_reactions() {
        return array(
            '1f44d'     => '',
            '2764-fe0f' => '',
            '1f602'     => '',
            '1f62e'     => '',
            '1f44f'     => '',
            '1f389'     => '',
        );
    }

    public static function sanitize_call_reactions( $value ) {
        $list = array();
        if ( ! is_array( $value ) ) return $list;

        foreach ( $value as $key => $name ) {
            $key = strtolower( (string) $key );
            if ( ! preg_match( '/^[0-9a-f]{1,6}(-[0-9a-f]{1,6}){0,9}$/', $key ) ) continue;
            foreach ( explode( '-', $key ) as $code_point ) {
                $code = hexdec( $code_point );
                if ( $code < 0x20 || ( $code >= 0x7f && $code < 0xa0 ) || ( $code >= 0xd800 && $code <= 0xdfff ) || $code > 0x10ffff ) continue 2;
            }
            $list[ $key ] = '';
            if ( count( $list ) >= self::CALL_REACTIONS_MAX ) break;
        }

        return $list;
    }

    public static function call_reactions( $settings ) {
        $on = array(
            'private'    => ( $settings['callReactionsPrivate'] ?? '1' ) === '1',
            'groupVideo' => ( $settings['callReactionsGroupVideo'] ?? '1' ) === '1',
            'groupAudio' => ( $settings['callReactionsGroupAudio'] ?? '1' ) === '1',
        );

        if ( ! in_array( true, $on, true ) ) return null;

        $list    = $settings['callReactionsList'] ?? self::default_call_reactions();
        $offered = array();

        foreach ( self::sanitize_call_reactions( $list ) as $key => $name ) {
            $emoji = '';
            foreach ( explode( '-', $key ) as $code_point ) {
                $emoji .= html_entity_decode( '&#x' . $code_point . ';', ENT_QUOTES, 'UTF-8' );
            }
            if ( $emoji !== '' && ! in_array( $emoji, $offered, true ) ) $offered[] = $emoji;
        }

        $any = ( $settings['callReactionsAnyEmoji'] ?? '0' ) === '1';

        if ( empty( $offered ) && ! $any ) return null;

        return array_merge( $on, array(
            'placement' => self::call_reaction_placement( $settings['callReactionsPlacement'] ?? 'random' ),
            'frequency' => self::call_reaction_frequency( $settings['callReactionsFrequency'] ?? 'low' ),
            'offered'   => $offered,
            'any'       => $any,
        ) );
    }

    private static function call_reaction_placement( $value ) {
        return in_array( $value, array( 'left', 'center', 'right' ), true ) ? $value : 'random';
    }

    private static function call_reaction_frequency( $value ) {
        return in_array( $value, array( 'normal', 'high', 'unlimited' ), true ) ? $value : 'low';
    }

    public function sanitize_array_recursive( $arr ) {
        $sanitized = array();
        foreach ( $arr as $key => $value ) {
            $safe_key = is_string( $key ) ? sanitize_text_field( $key ) : $key;
            if ( is_array( $value ) ) {
                $sanitized[ $safe_key ] = $this->sanitize_array_recursive( $value );
            } else if ( is_string( $value ) ) {
                $sanitized[ $safe_key ] = sanitize_text_field( $value );
            } else {
                $sanitized[ $safe_key ] = $value;
            }
        }
        return $sanitized;
    }

    public function sanitize_emoji_data( $emojies ) {
        return $this->sanitize_array_recursive( $emojies );
    }

    public function sanitize_svg( $svg ) {
        $allowed_attrs = array(
            'xmlns'             => true,
            'xmlns:xlink'       => true,
            'viewbox'           => true,
            'width'             => true,
            'height'            => true,
            'fill'              => true,
            'stroke'            => true,
            'stroke-width'      => true,
            'stroke-linecap'    => true,
            'stroke-linejoin'   => true,
            'stroke-miterlimit' => true,
            'stroke-dasharray'  => true,
            'stroke-dashoffset' => true,
            'stroke-opacity'    => true,
            'fill-opacity'      => true,
            'fill-rule'         => true,
            'clip-rule'         => true,
            'opacity'           => true,
            'transform'         => true,
            'd'                 => true,
            'cx'                => true,
            'cy'                => true,
            'r'                 => true,
            'rx'                => true,
            'ry'                => true,
            'x'                 => true,
            'y'                 => true,
            'x1'                => true,
            'y1'                => true,
            'x2'                => true,
            'y2'                => true,
            'points'            => true,
            'id'                => true,
            'class'             => true,
            'style'             => true,
            'preserveaspectratio' => true,
        );
        $allowed_tags = array(
            'svg'      => $allowed_attrs,
            'g'        => $allowed_attrs,
            'path'     => $allowed_attrs,
            'circle'   => $allowed_attrs,
            'ellipse'  => $allowed_attrs,
            'rect'     => $allowed_attrs,
            'line'     => $allowed_attrs,
            'polyline' => $allowed_attrs,
            'polygon'  => $allowed_attrs,
            'title'    => $allowed_attrs,
            'desc'     => $allowed_attrs,
            'defs'     => $allowed_attrs,
            'use'      => $allowed_attrs,
        );
        return wp_kses( $svg, $allowed_tags );
    }

    public function video_effects_settings()
    {
        $video_effects = function_exists( 'wordplus_video_effects' ) ? wordplus_video_effects() : null;

        if ( ! $video_effects ) {
            return array();
        }

        return array(
            'callBackgrounds'    => wp_list_pluck( $video_effects->pictures(), 'id' ),
            'callOwnBackgrounds' => method_exists( $video_effects, 'own_pictures' ) && $video_effects->own_pictures() ? '1' : '0',
            'callNoiseDefault'   => method_exists( $video_effects, 'noise_default' ) ? $video_effects->noise_default() : 'off',
        );
    }

    public function save_video_effects( $settings )
    {
        $video_effects = function_exists( 'wordplus_video_effects' ) ? wordplus_video_effects() : null;
        $keys          = array( 'callBackgrounds', 'callOwnBackgrounds', 'callNoiseDefault' );

        if ( $video_effects && array_intersect( $keys, array_keys( $settings ) ) ) {
            $video_effects->save(
                array_key_exists( 'callBackgrounds', $settings ) ? (array) $settings['callBackgrounds'] : null,
                null,
                array_key_exists( 'callOwnBackgrounds', $settings ) ? $settings['callOwnBackgrounds'] === '1' : null
            );

            if ( array_key_exists( 'callNoiseDefault', $settings ) && method_exists( $video_effects, 'noise_default' ) ) {
                $video_effects->save( null, null, null, $settings['callNoiseDefault'] === 'auto' ? 'auto' : 'off' );
            }
        }

        unset( $settings['callHighQualityEffects'] );

        foreach ( $keys as $key ) {
            unset( $settings[ $key ] );
        }

        return $settings;
    }

    const RECORDING_KEYS = array(
        'recordingEnabled'     => 'enabled',
        'recordingLayout'      => 'layout',
        'recordingAudioLayout' => 'audio_layout',
        'recordingSize'        => 'size',
        'recordingTheme'       => 'theme',
        'recordingLogo'        => 'logo',
        'recordingLogoPosition' => 'logo_position',
        'recordingLogoWidth'   => 'logo_width',
        'recordingLogoX'       => 'logo_x',
        'recordingLogoY'       => 'logo_y',
        'recordingLogoOpacity' => 'logo_opacity',
        'recordingNames'       => 'names',
        'recordingMic'         => 'mic',
        'recordingSpeaking'    => 'speaking',
        'recordingCameraOff'   => 'camera_off',
        'recordingTranscript'  => 'transcript',
        'recordingLanguage'    => 'language',
        'recordingLocation'    => 'location',
        'recordingExtraAudio'  => 'extra_audio',
        'recordingExtraScreen' => 'extra_screen',
        'recordingKeepSources' => 'keep_sources',
        'recordingKeepDays'    => 'keep_days',
        'recordingTell'        => 'tell',
        'recordingCard'        => 'card',
        'recordingList'        => 'list',
    );

    public function recording_settings()
    {
        $recording = function_exists( 'wordplus_recording' ) ? wordplus_recording() : null;

        if ( ! $recording ) {
            return array();
        }

        $stored   = $recording->settings();
        $settings = array();

        foreach ( self::RECORDING_KEYS as $key => $sdk_key ) {
            if ( ! array_key_exists( $sdk_key, $stored ) ) {
                continue;
            }

            $value            = $stored[ $sdk_key ];
            $settings[ $key ] = is_bool( $value ) ? ( $value ? '1' : '0' ) : (string) $value;
        }

        return $settings;
    }

    public function recording_init_data()
    {
        $recording = function_exists( 'wordplus_recording' ) ? wordplus_recording() : null;

        if ( ! $recording || ! method_exists( $recording, 'admin_state' ) ) {
            return null;
        }

        $state = $recording->admin_state();

        return array(
            'locations' => $state['locations'],
            'storage'   => isset( $state['storage'] ) ? $state['storage'] : '',
            'credits'   => $state['credits'],
            'logo'      => $state['logo'],
            'accent'    => class_exists( 'Better_Messages_Design' ) ? Better_Messages_Design::instance()->get_accent_color_hex( 'light' ) : '',
            'languages' => isset( $state['languages'] ) ? $state['languages'] : array(),
            'held'      => isset( $state['held'] ) ? (int) $state['held'] : 0,
        );
    }

    public function save_recording( $settings )
    {
        $recording = function_exists( 'wordplus_recording' ) ? wordplus_recording() : null;
        $changes   = array();

        foreach ( self::RECORDING_KEYS as $key => $sdk_key ) {
            if ( array_key_exists( $key, $settings ) ) {
                $changes[ $sdk_key ] = $settings[ $key ];
                unset( $settings[ $key ] );
            }
        }

        if ( $recording && $changes ) {
            $recording->save( $changes );
        }

        return $settings;
    }

    public function save_ai_keys( $settings )
    {
        $ai = function_exists( 'wordplus_ai' ) ? wordplus_ai() : null;

        if ( ! $ai || ! class_exists( 'Better_Messages_AI' ) ) {
            return $settings;
        }

        $stored = $this->get_stored_settings();

        foreach ( Better_Messages_AI::KEY_SETTINGS as $key => $provider ) {
            if ( ! array_key_exists( $key, $settings ) ) {
                continue;
            }

            $typed = trim( (string) $settings[ $key ] );
            $plain = isset( $stored[ $key ] ) ? trim( (string) $stored[ $key ] ) : '';

            if ( $plain !== '' ) {
                $ai->keys()->adopt( $provider, $plain, '', 'better-messages' );
            }

            if ( $typed !== '' && $typed !== $ai->keys()->get( $provider ) ) {
                $ai->keys()->save( $provider, $typed, '', array( 'by' => 'better-messages' ) );

                if ( class_exists( 'Better_Messages_AI_Provider_Factory' ) ) {
                    Better_Messages_AI_Provider_Factory::create( $provider )->check_api_key();
                }
            }

            $settings[ $key ] = '';
        }

        return $settings;
    }

    public function update_settings( $settings )
    {
        $settings = $this->save_video_effects( $settings );
        $settings = $this->save_recording( $settings );
        $settings = $this->save_ai_keys( $settings );

        $this->settings = $this->get_stored_settings();

        if( isset( $settings['emojiSettings'] ) && ! empty( trim($settings['emojiSettings']) ) ){
            $emojies = json_decode( wp_unslash($settings['emojiSettings']), true );
            $emojies = $this->sanitize_emoji_data( $emojies );
            update_option( 'bm-emoji-set-2', $emojies );
            update_option( 'bm-emoji-hash', hash('md5', json_encode($emojies) ) );
            unset($settings['emojiSettings']);
        }

        if ( !isset( $settings['PSminiGroupsEnable'] ) ) {
            $settings['PSminiGroupsEnable'] = '0';
        }
        if ( !isset( $settings['PScombinedGroupsEnable'] ) ) {
            $settings['PScombinedGroupsEnable'] = '0';
        }
        if ( !isset( $settings['PSmobileGroupsEnable'] ) ) {
            $settings['PSmobileGroupsEnable'] = '0';
        }

        foreach ( array( 'PGforceMiniChat', 'PGprofilePMButton', 'PGuserListButton', 'PGenableFriends', 'PGonlyFriendsMode', 'PGminiFriendsEnable', 'PGcombinedFriendsEnable', 'PGmobileFriendsEnable', 'PGenableGroups', 'PGenableGroupsFiles', 'PGenableGroupsEmails', 'PGenableGroupsPushs', 'PGminiGroupsEnable', 'PGcombinedGroupsEnable', 'PGmobileGroupsEnable' ) as $switch ) {
            if ( ! isset( $settings[ $switch ] ) ) {
                $settings[ $switch ] = '0';
            }
        }

        if ( !isset( $settings['UMminiGroupsEnable'] ) ) {
            $settings['UMminiGroupsEnable'] = '0';
        }
        if ( !isset( $settings['UMcombinedGroupsEnable'] ) ) {
            $settings['UMcombinedGroupsEnable'] = '0';
        }
        if ( !isset( $settings['UMmobileGroupsEnable'] ) ) {
            $settings['UMmobileGroupsEnable'] = '0';
        }
        if ( !isset( $settings['privateThreadInvite'] ) ) {
            $settings['privateThreadInvite'] = '0';
        }
        if ( !isset( $settings['PSonlyFriendsMode'] ) ) {
            $settings['PSonlyFriendsMode'] = '0';
        }
        if ( !isset( $settings['PSminiFriendsEnable'] ) ) {
            $settings['PSminiFriendsEnable'] = '0';
        }
        if ( !isset( $settings['PScombinedFriendsEnable'] ) ) {
            $settings['PScombinedFriendsEnable'] = '0';
        }
        if ( !isset( $settings['PSmobileFriendsEnable'] ) ) {
            $settings['PSmobileFriendsEnable'] = '0';
        }

        if ( !isset( $settings['PSenableGroups'] ) ) {
            $settings['PSenableGroups'] = '0';
        }
        if ( !isset( $settings['PSenableGroupsFiles'] ) ) {
            $settings['PSenableGroupsFiles'] = '0';
        }
        if ( !isset( $settings['PSenableGroupsEmails'] ) ) {
            $settings['PSenableGroupsEmails'] = '0';
        }

        if ( !isset( $settings['PSenableGroupsPushs'] ) ) {
            $settings['PSenableGroupsPushs'] = '0';
        }

        if ( !isset( $settings['UMenableGroups'] ) ) {
            $settings['UMenableGroups'] = '0';
        }
        if ( !isset( $settings['UMenableGroupsFiles'] ) ) {
            $settings['UMenableGroupsFiles'] = '0';
        }
        if ( !isset( $settings['UMenableGroupsEmails'] ) ) {
            $settings['UMenableGroupsEmails'] = '0';
        }

        if ( !isset( $settings['UMenableGroupsPushs'] ) ) {
            $settings['UMenableGroupsPushs'] = '0';
        }

        if ( !isset( $settings['UMminiFriendsEnable'] ) ) {
            $settings['UMminiFriendsEnable'] = '0';
        }
        if ( !isset( $settings['UMcombinedFriendsEnable'] ) ) {
            $settings['UMcombinedFriendsEnable'] = '0';
        }
        if ( !isset( $settings['UMmobileFriendsEnable'] ) ) {
            $settings['UMmobileFriendsEnable'] = '0';
        }
        if ( !isset( $settings['sidebarUserToggle'] ) ) {
            $settings['sidebarUserToggle'] = '0';
        }

        if ( defined('FLUENT_COMMUNITY_PLUGIN_VERSION') ) {
            if ( ! isset( $settings['FCenableMessageButton'] ) ) {
                $settings['FCenableMessageButton'] = '0';
            }

            if ( ! isset( $settings['FcFullScreen'] ) ) {
                $settings['FcFullScreen'] = '0';
            }

            if ( ! isset( $settings['FcPageTitle'] ) ) {
                $settings['FcPageTitle'] = '0';
            }

            if ( ! isset( $settings['FCProfileVideoCall'] ) ) {
                $settings['FCProfileVideoCall'] = '0';
            }

            if ( ! isset( $settings['FCProfileAudioCall'] ) ) {
                $settings['FCProfileAudioCall'] = '0';
            }

            if ( ! isset( $settings['FCenableGroups'] ) ) {
                $settings['FCenableGroups'] = '0';
            }

            if ( ! isset( $settings['FCenableGroupsFiles'] ) ) {
                $settings['FCenableGroupsFiles'] = '0';
            }

            if ( ! isset( $settings['FCenableGroupsEmails'] ) ) {
                $settings['FCenableGroupsEmails'] = '0';
            }

            if ( ! isset( $settings['FCenableGroupsPushs'] ) ) {
                $settings['FCenableGroupsPushs'] = '0';
            }

            if ( ! isset( $settings['FCminiGroupsEnable'] ) ) {
                $settings['FCminiGroupsEnable'] = '0';
            }

            if ( ! isset( $settings['FCcombinedGroupsEnable'] ) ) {
                $settings['FCcombinedGroupsEnable'] = '0';
            }

            if ( ! isset( $settings['FCmobileGroupsEnable'] ) ) {
                $settings['FCmobileGroupsEnable'] = '0';
            }

            if ( ! isset( $settings['FCenableCourses'] ) ) {
                $settings['FCenableCourses'] = '0';
            }

            if ( ! isset( $settings['FCcourseChatButton'] ) ) {
                $settings['FCcourseChatButton'] = '0';
            }

            if ( ! isset( $settings['FCcourseInstructorButton'] ) ) {
                $settings['FCcourseInstructorButton'] = '0';
            }
        }

        if ( ! isset( $settings['coursesShowInfoCard'] ) ) {
            $settings['coursesShowInfoCard'] = '1';
        }

        if ( ! isset( $settings['enableCoursesEmails'] ) ) {
            $settings['enableCoursesEmails'] = '1';
        }

        if ( ! isset( $settings['enableCoursesPushs'] ) ) {
            $settings['enableCoursesPushs'] = '0';
        }

        foreach ( array(
            'TLminiCoursesEnable', 'TLcombinedCoursesEnable', 'TLmobileCoursesEnable',
            'LPminiCoursesEnable', 'LPcombinedCoursesEnable', 'LPmobileCoursesEnable',
            'LDminiCoursesEnable', 'LDcombinedCoursesEnable', 'LDmobileCoursesEnable',
            'MSminiCoursesEnable', 'MScombinedCoursesEnable', 'MSmobileCoursesEnable',
            'FCminiCoursesEnable', 'FCcombinedCoursesEnable', 'FCmobileCoursesEnable',
            'widgetIconCourses', 'widgetCoursesHideWhenEmpty', 'widgetCoursesShowSearch',
            'restrictViewMiniCourses', 'restrictViewSideCourses', 'restrictViewMobileCourses',
        ) as $key ) {
            if ( ! isset( $settings[ $key ] ) ) {
                $settings[ $key ] = ( in_array( $key, array(
                    'restrictViewMiniCourses', 'restrictViewSideCourses', 'restrictViewMobileCourses',
                ), true ) ) ? array() : ( $key === 'widgetCoursesShowSearch' ? '1' : '' );
                if ( in_array( $key, array(
                    'TLminiCoursesEnable', 'TLcombinedCoursesEnable', 'TLmobileCoursesEnable',
                    'LPminiCoursesEnable', 'LPcombinedCoursesEnable', 'LPmobileCoursesEnable',
                    'LDminiCoursesEnable', 'LDcombinedCoursesEnable', 'LDmobileCoursesEnable',
                    'MSminiCoursesEnable', 'MScombinedCoursesEnable', 'MSmobileCoursesEnable',
                    'widgetCoursesHideWhenEmpty',
                ), true ) ) {
                    $settings[ $key ] = '0';
                }
            }
        }

        if ( defined('SUREDASHBOARD_VER') ) {
            if ( ! isset( $settings['SDenableProfileButton'] ) ) {
                $settings['SDenableProfileButton'] = '0';
            }
            if ( ! isset( $settings['SDenableAuthorButton'] ) ) {
                $settings['SDenableAuthorButton'] = '0';
            }
            if ( ! isset( $settings['SDenableSidebarMessages'] ) ) {
                $settings['SDenableSidebarMessages'] = '0';
            }
            if ( ! isset( $settings['SDenableDropdownMessages'] ) ) {
                $settings['SDenableDropdownMessages'] = '0';
            }
            if ( ! isset( $settings['SDenableMobileMessages'] ) ) {
                $settings['SDenableMobileMessages'] = '0';
            }
            if ( ! isset( $settings['SDProfileVideoCall'] ) ) {
                $settings['SDProfileVideoCall'] = '0';
            }
            if ( ! isset( $settings['SDProfileAudioCall'] ) ) {
                $settings['SDProfileAudioCall'] = '0';
            }
        }

        if ( !isset( $settings['attachmentsEnable'] ) ) {
            $settings['attachmentsEnable'] = '0';
        }
        if ( !isset( $settings['attachmentsHide'] ) ) {
            $settings['attachmentsHide'] = '0';
        }
        if ( !isset( $settings['attachmentsProxy'] ) ) {
            $settings['attachmentsProxy'] = '0';
        }
        if ( !isset( $settings['attachmentsProxyMethod'] ) || !in_array( $settings['attachmentsProxyMethod'], array( 'php', 'xsendfile', 'xaccel', 'litespeed' ), true ) ) {
            $settings['attachmentsProxyMethod'] = 'php';
        }
        if ( !isset( $settings['attachmentsXAccelPrefix'] ) ) {
            $settings['attachmentsXAccelPrefix'] = '/bm-files/';
        }
        if ( !isset( $settings['attachmentsUploadMethod'] ) || !in_array( $settings['attachmentsUploadMethod'], array( 'tus', 'post' ), true ) ) {
            $settings['attachmentsUploadMethod'] = 'tus';
        }
        if ( !isset( $settings['attachmentsRandomizeFilenames'] ) ) {
            $settings['attachmentsRandomizeFilenames'] = '0';
        }
        if ( !isset( $settings['attachmentsBrowserEnable'] ) ) {
            $settings['attachmentsBrowserEnable'] = '0';
        }
        if ( !isset( $settings['attachmentsReplyThumbnail'] ) ) {
            $settings['attachmentsReplyThumbnail'] = '0';
        }
        if ( !isset( $settings['transcodingImageFormat'] ) || !in_array( $settings['transcodingImageFormat'], array( 'original', 'webp', 'avif', 'jpeg' ), true ) ) {
            $settings['transcodingImageFormat'] = 'original';
        }
        if ( !isset( $settings['transcodingImageQuality'] ) ) {
            $settings['transcodingImageQuality'] = 85;
        } else {
            $settings['transcodingImageQuality'] = max( 1, min( 100, intval( $settings['transcodingImageQuality'] ) ) );
        }
        if ( !isset( $settings['transcodingImageMaxResolution'] ) ) {
            $settings['transcodingImageMaxResolution'] = 0;
        } else {
            $settings['transcodingImageMaxResolution'] = max( 0, intval( $settings['transcodingImageMaxResolution'] ) );
        }
        if ( !isset( $settings['transcodingStripMetadata'] ) ) {
            $settings['transcodingStripMetadata'] = '0';
        }
        if ( !isset( $settings['transcodingVideoFormat'] ) || !in_array( $settings['transcodingVideoFormat'], array( 'original', 'mp4' ), true ) ) {
            $settings['transcodingVideoFormat'] = 'original';
        }
        if ( !isset( $settings['miniChatsEnable'] ) ) {
            $settings['miniChatsEnable'] = '0';
        }
        if ( !isset( $settings['combinedChatsEnable'] ) ) {
            $settings['combinedChatsEnable'] = '0';
        }
        if ( !isset( $settings['searchAllUsers'] ) ) {
            $settings['searchAllUsers'] = '0';
        }
        if ( !isset( $settings['disableSubject'] ) ) {
            $settings['disableSubject'] = '0';
        }
        if ( !isset( $settings['disableEnterForTouch'] ) ) {
            $settings['disableEnterForTouch'] = '0';
        }
        if ( !isset( $settings['mobileFullScreen'] ) ) {
            $settings['mobileFullScreen'] = '0';
        }
        if ( !isset( $settings['messagesStatus'] ) ) {
            $settings['messagesStatus'] = '0';
        }
        if ( !isset( $settings['messagesStatusList'] ) ) {
            $settings['messagesStatusList'] = '0';
        }
        if ( !isset( $settings['messagesStatusDetailed'] ) ) {
            $settings['messagesStatusDetailed'] = '0';
        }
        if ( !isset( $settings['allowDeleteMessages'] ) ) {
            $settings['allowDeleteMessages'] = '0';
        }
        if ( !isset( $settings['fastStart'] ) ) {
            $settings['fastStart'] = '0';
        }
        if ( !isset( $settings['miniFriendsEnable'] ) ) {
            $settings['miniFriendsEnable'] = '0';
        }
        if ( !isset( $settings['miniThreadsEnable'] ) ) {
            $settings['miniThreadsEnable'] = '0';
        }
        if ( !isset( $settings['miniAIBotsEnable'] ) ) {
            $settings['miniAIBotsEnable'] = '0';
        }
        if ( !isset( $settings['miniChatRoomsEnable'] ) ) {
            $settings['miniChatRoomsEnable'] = '0';
        }
        if ( !isset( $settings['miniUsersEnable'] ) ) {
            $settings['miniUsersEnable'] = '0';
        }
        if ( !isset( $settings['chatRoomsShowOnline'] ) ) {
            $settings['chatRoomsShowOnline'] = '0';
        }
        foreach ( array(
            'combinedAIBotsEnable', 'combinedChatRoomsEnable', 'combinedUsersEnable',
            'mobileAIBotsEnable', 'mobileChatRoomsEnable', 'mobileUsersEnable',
            'miniWidgetsIconsOnly', 'sidePanelIconsOnly', 'mobileTabsIconsOnly',
            'widgetUsersOnlineOnly', 'widgetUsersOnlineFirst',
            'widgetUsersShowOnlineCount'
        ) as $bm_flag ) {
            if ( ! isset( $settings[ $bm_flag ] ) ) $settings[ $bm_flag ] = '0';
        }
        foreach ( array(
            'widgetIconMessages', 'widgetIconFriends', 'widgetIconGroups',
            'widgetIconAIBots', 'widgetIconChatRooms', 'widgetIconUsers'
        ) as $bm_icon_key ) {
            if ( ! isset( $settings[ $bm_icon_key ] ) ) $settings[ $bm_icon_key ] = '';
        }
        if ( !isset( $settings['restrictViewMiniAIBots'] ) ) {
            $settings['restrictViewMiniAIBots'] = [];
        }
        if ( !isset( $settings['restrictViewMiniChatRooms'] ) ) {
            $settings['restrictViewMiniChatRooms'] = [];
        }
        if ( !isset( $settings['restrictViewMiniUsers'] ) ) {
            $settings['restrictViewMiniUsers'] = [];
        }
        foreach ( array(
            'restrictViewSideThreads', 'restrictViewSideFriends', 'restrictViewSideGroups',
            'restrictViewSideAIBots', 'restrictViewSideChatRooms', 'restrictViewSideUsers',
            'restrictViewMobileThreads', 'restrictViewMobileFriends', 'restrictViewMobileGroups',
            'restrictViewMobileAIBots', 'restrictViewMobileChatRooms', 'restrictViewMobileUsers',
        ) as $bm_restrict_key ) {
            if ( ! isset( $settings[ $bm_restrict_key ] ) || ! is_array( $settings[ $bm_restrict_key ] ) ) {
                $settings[ $bm_restrict_key ] = [];
            }
        }
        if ( ! isset( $settings['widgetAIBotsDisplayMode'] ) || ! in_array( $settings['widgetAIBotsDisplayMode'], array( 'all', 'specific' ), true ) ) {
            $settings['widgetAIBotsDisplayMode'] = 'all';
        }
        if ( ! isset( $settings['widgetAIBotsIds'] ) || ! is_array( $settings['widgetAIBotsIds'] ) ) {
            $settings['widgetAIBotsIds'] = array();
        }
        if ( ! isset( $settings['widgetChatRoomsDisplayMode'] ) || ! in_array( $settings['widgetChatRoomsDisplayMode'], array( 'all', 'specific' ), true ) ) {
            $settings['widgetChatRoomsDisplayMode'] = 'all';
        }
        if ( ! isset( $settings['widgetChatRoomsIds'] ) || ! is_array( $settings['widgetChatRoomsIds'] ) ) {
            $settings['widgetChatRoomsIds'] = array();
        }
        if ( ! isset( $settings['widgetUsersDisplayMode'] ) || ! in_array( $settings['widgetUsersDisplayMode'], array( 'all', 'roles', 'specific' ), true ) ) {
            $settings['widgetUsersDisplayMode'] = 'all';
        }
        if ( ! isset( $settings['widgetUsersRoles'] ) || ! is_array( $settings['widgetUsersRoles'] ) ) {
            $settings['widgetUsersRoles'] = array();
        }
        if ( ! isset( $settings['widgetUsersIds'] ) || ! is_array( $settings['widgetUsersIds'] ) ) {
            $settings['widgetUsersIds'] = array();
        }
        if ( ! isset( $settings['widgetUsersSortBy'] ) || ! in_array( $settings['widgetUsersSortBy'], array( 'last_active', 'display_name', 'newest' ), true ) ) {
            $settings['widgetUsersSortBy'] = 'last_active';
        }
        foreach ( array(
            'widgetFriendsHideWhenEmpty', 'widgetGroupsHideWhenEmpty',
            'widgetAIBotsHideWhenEmpty', 'widgetChatRoomsHideWhenEmpty',
            'widgetUsersHideWhenEmpty',
        ) as $bm_hide_key ) {
            if ( ! isset( $settings[ $bm_hide_key ] ) ) {
                $settings[ $bm_hide_key ] = '0';
            }
        }
        foreach ( array(
            'widgetFriendsShowSearch', 'widgetGroupsShowSearch',
            'widgetAIBotsShowSearch', 'widgetChatRoomsShowSearch',
            'widgetUsersShowSearch', 'chatRoomsJoinOnClick', 'chatRoomsShowLastMessage',
        ) as $bm_show_search_key ) {
            if ( ! isset( $settings[ $bm_show_search_key ] ) ) {
                $settings[ $bm_show_search_key ] = '1';
            }
        }
        if ( !isset( $settings['friendsMode'] ) ) {
            $settings['friendsMode'] = '0';
        }
        if ( !isset( $settings['singleThreadMode'] ) ) {
            $settings['singleThreadMode'] = '0';
        }
        if ( !isset( $settings['newThreadMode'] ) ) {
            $settings['newThreadMode'] = '0';
        }
        if ( !isset( $settings['disableGroupThreads'] ) ) {
            $settings['disableGroupThreads'] = '0';
        }
        if ( !isset( $settings['mobilePopup'] ) ) {
            $settings['mobilePopup'] = '0';
        }
        if ( !isset( $settings['autoFullScreen'] ) ) {
            $settings['autoFullScreen'] = '0';
        }
        if ( !isset( $settings['tapToOpenMsg'] ) ) {
            $settings['tapToOpenMsg'] = '0';
        }
        if ( !isset( $settings['mobileSwipeBack'] ) ) {
            $settings['mobileSwipeBack'] = '0';
        }
        if ( !isset( $settings['oEmbedEnable'] ) ) {
            $settings['oEmbedEnable'] = '0';
        }
        if ( !isset( $settings['disableEnterForDesktop'] ) ) {
            $settings['disableEnterForDesktop'] = '0';
        }
        if ( !isset( $settings['allowEnterToSendControl'] ) ) {
            $settings['allowEnterToSendControl'] = '0';
        }
        if ( !isset( $settings['restrictNewThreads'] ) ) {
            $settings['restrictNewThreads'] = [];
        }

        if( ! isset( $settings['messagesPremoderationRolesNewConv'] ) ){
            $settings['messagesPremoderationRolesNewConv'] = [];
        }

        if( ! isset( $settings['messagesPremoderationRolesReplies'] ) ){
            $settings['messagesPremoderationRolesReplies'] = [];
        }

        if( ! isset( $settings['messagesModerateFirstTimeSenders'] ) ){
            $settings['messagesModerateFirstTimeSenders'] = '0';
        }

        if( ! isset( $settings['messagesModerationNotificationEmails'] ) ){
            $settings['messagesModerationNotificationEmails'] = '';
        }

        if( ! isset( $settings['aiModerationEnabled'] ) ){
            $settings['aiModerationEnabled'] = '0';
        }

        if( ! isset( $settings['aiModerationLocked'] ) || $settings['aiModerationLocked'] !== '0' ){
            $settings['aiModerationLocked'] = '1';
        }

        if( $settings['aiModerationEnabled'] !== '1' ) {
            $existing = $this->settings;
            if( ! isset( $settings['aiModerationAction'] ) ){
                $settings['aiModerationAction'] = isset( $existing['aiModerationAction'] ) ? $existing['aiModerationAction'] : 'flag';
            }
            if( ! isset( $settings['aiModerationImages'] ) ){
                $settings['aiModerationImages'] = isset( $existing['aiModerationImages'] ) ? $existing['aiModerationImages'] : '0';
            }
            if( ! isset( $settings['aiModerationCategories'] ) ){
                $settings['aiModerationCategories'] = isset( $existing['aiModerationCategories'] ) ? $existing['aiModerationCategories'] : [];
            }
            if( ! isset( $settings['aiModerationThreshold'] ) ){
                $settings['aiModerationThreshold'] = isset( $existing['aiModerationThreshold'] ) ? $existing['aiModerationThreshold'] : '0.5';
            }
            if( ! isset( $settings['aiModerationBypassRoles'] ) ){
                $settings['aiModerationBypassRoles'] = isset( $existing['aiModerationBypassRoles'] ) ? $existing['aiModerationBypassRoles'] : [];
            }
        } else {
            if( ! isset( $settings['aiModerationAction'] ) ){
                $settings['aiModerationAction'] = 'flag';
            }
            if( ! isset( $settings['aiModerationImages'] ) ){
                $settings['aiModerationImages'] = '0';
            }
            if( ! isset( $settings['aiModerationCategories'] ) ){
                $settings['aiModerationCategories'] = [];
            }
            if( ! isset( $settings['aiModerationThreshold'] ) ){
                $settings['aiModerationThreshold'] = '0.5';
            }
            if( ! isset( $settings['aiModerationBypassRoles'] ) ){
                $settings['aiModerationBypassRoles'] = [];
            }
        }

        if( isset( $settings['aiModerationThreshold'] ) ){
            $settings['aiModerationThreshold'] = max( 0, min( 1, (float) $settings['aiModerationThreshold'] ) );
            $settings['aiModerationThreshold'] = (string) $settings['aiModerationThreshold'];
        }

        if( ! isset( $settings['aiTranslationEnabled'] ) ){
            $settings['aiTranslationEnabled'] = '0';
        }

        if ( !isset( $settings['aiTranslationLanguages'] ) ) {
            $existing = $this->settings;
            $settings['aiTranslationLanguages'] = isset( $existing['aiTranslationLanguages'] ) ? $existing['aiTranslationLanguages'] : [];
        }

        foreach ( [ 'aiTranslationDefaultOn' => '0', 'aiTranslationPrivate' => '1', 'aiTranslationGroups' => '1', 'aiTranslationChatRooms' => '1', 'aiTranslationBots' => '1' ] as $translation_key => $translation_default ) {
            if ( ! isset( $settings[ $translation_key ] ) ) {
                $settings[ $translation_key ] = $translation_default;
            }
        }

        if ( ! isset( $settings['aiTranslationRoles'] ) ) {
            $existing = $this->settings;
            $settings['aiTranslationRoles'] = isset( $existing['aiTranslationRoles'] ) ? $existing['aiTranslationRoles'] : [];
        }

        if ( ! isset( $settings['invisibleModeRoles'] ) ) {
            $existing = $this->settings;
            $settings['invisibleModeRoles'] = isset( $existing['invisibleModeRoles'] ) ? $existing['invisibleModeRoles'] : [];
        }

        if ( !isset( $settings['restrictBlockUsers'] ) ) {
            $settings['restrictBlockUsers'] = [];
        }
        if ( !isset( $settings['restrictBlockUsersImmun'] ) ) {
            $settings['restrictBlockUsersImmun'] = [];
        }
        if ( !isset( $settings['bulkMessagingRoles'] ) ) {
            $settings['bulkMessagingRoles'] = [];
        }
        if ( !isset( $settings['administrationRoles'] ) ) {
            $settings['administrationRoles'] = [];
        }
        if ( !isset( $settings['restrictNewReplies'] ) ) {
            $settings['restrictNewReplies'] = [];
        }
        if ( !isset( $settings['restrictCalls'] ) ) {
            $settings['restrictCalls'] = [];
        }
        if ( !isset( $settings['restrictViewMessages'] ) ) {
            $settings['restrictViewMessages'] = [];
        }
        if ( !isset( $settings['restrictViewMiniThreads'] ) ) {
            $settings['restrictViewMiniThreads'] = [];
        }
        if ( !isset( $settings['restrictRoleBlock'] ) ) {
            $settings['restrictRoleBlock'] = [];
        }
        if ( !isset( $settings['restrictViewMiniFriends'] ) ) {
            $settings['restrictViewMiniFriends'] = [];
        }
        if ( !isset( $settings['restrictViewMiniGroups'] ) ) {
            $settings['restrictViewMiniGroups'] = [];
        }
        if ( !isset( $settings['restrictMobilePopup'] ) ) {
            $settings['restrictMobilePopup'] = [];
        }
        if ( !isset( $settings['restrictVoiceMessages'] ) ) {
            $settings['restrictVoiceMessages'] = [];
        }
        if ( !isset( $settings['restrictVideoMessages'] ) ) {
            $settings['restrictVideoMessages'] = [];
        }
        if ( !isset( $settings['miniWidgetsOrder'] ) ) {
            $settings['miniWidgetsOrder'] = [];
        }
        if ( !isset( $settings['miniWidgetsStyle'] ) ) {
            $settings['miniWidgetsStyle'] = 'classic';
        }
        if ( !isset( $settings['miniWidgetsAnimation'] ) ) {
            $settings['miniWidgetsAnimation'] = '1';
        }
        if ( !isset( $settings['bubbleChatHeads'] ) ) {
            $settings['bubbleChatHeads'] = '0';
        }
        if ( !isset( $settings['bubbleChatHeadsLimit'] ) ) {
            $settings['bubbleChatHeadsLimit'] = '5';
        }
        if ( !isset( $settings['bubbleIcon'] ) ) {
            $settings['bubbleIcon'] = 'comment';
        }
        if ( !isset( $settings['bubbleCloseOnOutside'] ) ) {
            $settings['bubbleCloseOnOutside'] = '0';
        }
        if ( !isset( $settings['rememberLastTab'] ) ) {
            $settings['rememberLastTab'] = '0';
        }
        if ( !isset( $settings['sidePanelTabsOrder'] ) ) {
            $settings['sidePanelTabsOrder'] = [];
        }
        if ( !isset( $settings['widgetMessagesShowUnreadCount'] ) ) {
            $settings['widgetMessagesShowUnreadCount'] = '1';
        }
        if ( !isset( $settings['mobileTabsOrder'] ) ) {
            $settings['mobileTabsOrder'] = [];
        }
        if ( !isset( $settings['videoCalls'] ) ) {
            $settings['videoCalls'] = '0';
        }
        if ( !isset( $settings['audioCalls'] ) ) {
            $settings['audioCalls'] = '0';
        }
        if ( !isset( $settings['userListButton'] ) ) {
            $settings['userListButton'] = '0';
        }
        if ( !isset( $settings['UMuserListButton'] ) ) {
            $settings['UMuserListButton'] = '0';
        }
        if ( !isset( $settings['combinedView'] ) ) {
            $settings['combinedView'] = '0';
        }
        if ( !isset( $settings['enablePushNotifications'] ) ) {
            $settings['enablePushNotifications'] = '0';
        }
        if ( !isset( $settings['allowMuteThreads'] ) ) {
            $settings['allowMuteThreads'] = '0';
        }
        if ( !isset( $settings['callsRevertIcons'] ) ) {
            $settings['callsRevertIcons'] = '0';
        }
        if ( !isset( $settings['callsMutedHint'] ) ) {
            $settings['callsMutedHint'] = '1';
        }
        if ( !isset( $settings['callsLocalRecord'] ) ) {
            $settings['callsLocalRecord'] = '1';
        }
        if ( !isset( $settings['callsLocalScreenshot'] ) ) {
            $settings['callsLocalScreenshot'] = '1';
        }
        if ( !isset( $settings['callsLocalCaptureTell'] ) ) {
            $settings['callsLocalCaptureTell'] = 'recording';
        }
        if ( !isset( $settings['callsMissingBackground'] ) ) {
            $settings['callsMissingBackground'] = 'hold';
        }
        if ( !isset( $settings['callRequestTimeLimit'] ) ) {
            $settings['callRequestTimeLimit'] = '30';
        }
        if ( !isset( $settings['fixedHeaderHeight'] ) ) {
            $settings['fixedHeaderHeight'] = '0';
        }
        if ( !isset( $settings['mobilePopupLocationBottom'] ) ) {
            $settings['mobilePopupLocationBottom'] = '0';
        }
        if ( !isset( $settings['callsLimitFriends'] ) ) {
            $settings['callsLimitFriends'] = '0';
        }
        if ( !isset( $settings['stopBPNotifications'] ) ) {
            $settings['stopBPNotifications'] = '0';
        }
        if ( !isset( $settings['restrictThreadsDeleting'] ) ) {
            $settings['restrictThreadsDeleting'] = '0';
        }
        if ( !isset( $settings['disableFavoriteMessages'] ) ) {
            $settings['disableFavoriteMessages'] = '0';
        }
        if ( !isset( $settings['enableUnreadFilter'] ) ) {
            $settings['enableUnreadFilter'] = '0';
        }
        if ( !isset( $settings['disableSearch'] ) ) {
            $settings['disableSearch'] = '0';
        }
        if ( !isset( $settings['disableUserSettings'] ) ) {
            $settings['disableUserSettings'] = '0';
        }
        if ( !isset( $settings['disableNewThread'] ) ) {
            $settings['disableNewThread'] = '0';
        }
        if ( !isset( $settings['profileVideoCall'] ) ) {
            $settings['profileVideoCall'] = '0';
        }
        if ( !isset( $settings['profileAudioCall'] ) ) {
            $settings['profileAudioCall'] = '0';
        }
        if ( !isset( $settings['directoryAudioCall'] ) ) {
            $settings['directoryAudioCall'] = '0';
        }
        if ( !isset( $settings['directoryVideoCall'] ) ) {
            $settings['directoryVideoCall'] = '0';
        }
        if ( !isset( $settings['peepsoProfileVideoCall'] ) ) {
            $settings['peepsoProfileVideoCall'] = '0';
        }
        if ( !isset( $settings['peepsoProfileAudioCall'] ) ) {
            $settings['peepsoProfileAudioCall'] = '0';
        }
        if ( !isset( $settings['miniChatAudioCall'] ) ) {
            $settings['miniChatAudioCall'] = '0';
        }
        if ( !isset( $settings['miniChatVideoCall'] ) ) {
            $settings['miniChatVideoCall'] = '0';
        }
        if ( !isset( $settings['disableUsersSearch'] ) ) {
            $settings['disableUsersSearch'] = '0';
        }
        if ( !isset( $settings['miniChatMaximize'] ) ) {
            $settings['miniChatMaximize'] = '0';
        }
        if ( !isset( $settings['disableOnSiteNotification'] ) ) {
            $settings['disableOnSiteNotification'] = '0';
        }
        if ( !isset( $settings['allowOnSiteNotificationControl'] ) ) {
            $settings['allowOnSiteNotificationControl'] = '0';
        }
        if ( !isset( $settings['allowSoundDisable'] ) ) {
            $settings['allowSoundDisable'] = '0';
        }

        if ( !isset( $settings['enableGroups'] ) ) {
            $settings['enableGroups'] = '0';
        }

        if ( !isset( $settings['enableMiniGroups'] ) ) {
            $settings['enableMiniGroups'] = '0';
        }

        if ( !isset( $settings['allowGroupLeave'] ) ) {
            $settings['allowGroupLeave'] = '0';
        }

        if ( !isset( $settings['enableReplies'] ) ) {
            $settings['enableReplies'] = '0';
        }

        if ( !isset( $settings['enableSelfReplies'] ) ) {
            $settings['enableSelfReplies'] = '0';
        }

        if ( !isset( $settings['enableSelfQuotes'] ) ) {
            $settings['enableSelfQuotes'] = '1';
        }

        if ( !isset( $settings['allowEditMessages'] ) ) {
            $settings['allowEditMessages'] = '0';
        }

        if ( !isset( $settings['editMessageTimeLimit'] ) ) {
            $settings['editMessageTimeLimit'] = 0;
        }

        if ( !isset( $settings['maximumMessageLength'] ) ) {
            $settings['maximumMessageLength'] = 0;
        }

        if ( !isset( $settings['maxParticipants'] ) ) {
            $settings['maxParticipants'] = 0;
        }

        if ( !isset( $settings['enableNiceLinks'] ) ) {
            $settings['enableNiceLinks'] = '0';
        }

        if ( !isset( $settings['userStatuses'] ) ) {
            $settings['userStatuses'] = '0';
        }

        if ( !isset( $settings['autoAwayMembers'] ) ) {
            $settings['autoAwayMembers'] = '0';
        }

        if ( !isset( $settings['accountRow'] ) ) {
            $settings['accountRow'] = '0';
        }

        if ( !isset( $settings['markUnread'] ) ) {
            $settings['markUnread'] = '0';
        }

        if ( !isset( $settings['myProfileButton'] ) ) {
            $settings['myProfileButton'] = '0';
        }

        if ( !isset( $settings['titleNotifications'] ) ) {
            $settings['titleNotifications'] = '0';
        }

        if ( !isset( $settings['tabTitleBlink'] ) ) {
            $settings['tabTitleBlink'] = '0';
        }

        if ( !isset( $settings['tabFavicon'] ) ) {
            $settings['tabFavicon'] = '0';
        }

        if ( !isset( $settings['allowTabNotificationControl'] ) ) {
            $settings['allowTabNotificationControl'] = '0';
        }

        if ( !isset( $settings['restrictNewThreadsRemoveNewThreadButton'] ) ) {
            $settings['restrictNewThreadsRemoveNewThreadButton'] = '0';
        }

        if ( !isset( $settings['enableMiniCloseButton'] ) ) {
            $settings['enableMiniCloseButton'] = '0';
        }

        if ( !isset( $settings['enableMiniMaximizeButton'] ) ) {
            $settings['enableMiniMaximizeButton'] = '1';
        }

        if( ! isset( $settings['groupCallsGroups'] ) ){
            $settings['groupCallsGroups'] = '0';
        }

        if( ! isset( $settings['groupCallsThreads'] ) ){
            $settings['groupCallsThreads'] = '0';
        }

        if( ! isset( $settings['groupCallsChats'] ) ){
            $settings['groupCallsChats'] = '0';
        }

        if( ! isset( $settings['groupAudioCallsGroups'] ) ){
            $settings['groupAudioCallsGroups'] = '0';
        }

        if( ! isset( $settings['groupAudioCallsThreads'] ) ){
            $settings['groupAudioCallsThreads'] = '0';
        }

        if( ! isset( $settings['groupAudioCallsChats'] ) ){
            $settings['groupAudioCallsChats'] = '0';
        }

        if( ! isset( $settings['groupCallsEncryption'] ) ){
            $settings['groupCallsEncryption'] = '0';
        }

        if( ! isset( $settings['groupCallsPreJoin'] ) ){
            $settings['groupCallsPreJoin'] = '1';
        }

        if( ! isset( $settings['groupCallsMutedHint'] ) ){
            $settings['groupCallsMutedHint'] = '1';
        }

        if( ! isset( $settings['groupCallsAutoPip'] ) ){
            $settings['groupCallsAutoPip'] = '0';
        }

        foreach ( array( 'groupCallsLocalRecord', 'groupCallsLocalScreenshot', 'groupAudioCallsLocalRecord', 'groupAudioCallsLocalScreenshot' ) as $local_key ) {
            if( ! isset( $settings[ $local_key ] ) ){
                $settings[ $local_key ] = 'moderators';
            }
        }

        if( ! isset( $settings['groupCallsHandsForAll'] ) ){
            $settings['groupCallsHandsForAll'] = '0';
        }

        if( ! isset( $settings['allowUsersRestictNewThreads'] ) ){
            $settings['allowUsersRestictNewThreads'] = '0';
        }

        if( ! isset( $settings['enableGroupsEmails'] ) ){
            $settings['enableGroupsEmails'] = '0';
        }

        if( ! isset( $settings['enableGroupsPushs'] ) ){
            $settings['enableGroupsPushs'] = '0';
        }

        if( ! isset( $settings['desktopFullScreen'] ) ){
            $settings['desktopFullScreen'] = '0';
        }

        if( ! isset( $settings['friendsOnSiteNotifications'] ) ){
            $settings['friendsOnSiteNotifications'] = '0';
        }

        if( ! isset( $settings['groupsOnSiteNotifications'] ) ){
            $settings['groupsOnSiteNotifications'] = '0';
        }

        if( ! isset( $settings['enableUsersSuggestions'] ) ){
            $settings['enableUsersSuggestions'] = '0';
        }

        if( ! isset( $settings['hidePossibleBreakingElements'] ) ){
            $settings['hidePossibleBreakingElements'] = '0';
        }

        if( ! isset( $settings['createEmailTemplate'] ) ){
            $settings['createEmailTemplate'] = '0';
        }

        if( ! isset( $settings['bbPressAuthorDetailsLink'] ) ){
            $settings['bbPressAuthorDetailsLink'] = '0';
        }

        if( ! isset( $settings['enableGroupsFiles'] ) ){
            $settings['enableGroupsFiles'] = '0';
        }

        if( ! isset( $settings['combinedFriendsEnable'] ) ){
            $settings['combinedFriendsEnable'] = '0';
        }

        if( ! isset( $settings['combinedGroupsEnable'] ) ){
            $settings['combinedGroupsEnable'] = '0';
        }

        if( ! isset( $settings['mobileFriendsEnable'] ) ){
            $settings['mobileFriendsEnable'] = '0';
        }

        if( ! isset( $settings['mobileGroupsEnable'] ) ){
            $settings['mobileGroupsEnable'] = '0';
        }

        if( ! isset( $settings['umProfilePMButton'] ) ){
            $settings['umProfilePMButton'] = '0';
        }

        if( ! isset( $settings['umOnlyFriendsMode'] ) ){
            $settings['umOnlyFriendsMode'] = '0';
        }

        if( ! isset( $settings['umOnlyFollowersMode'] ) ){
            $settings['umOnlyFollowersMode'] = '0';
        }

        if( ! isset( $settings['allowUsersBlock'] ) ){
            $settings['allowUsersBlock'] = '0';
        }

        if( ! isset( $settings['allowReports'] ) ){
            $settings['allowReports'] = '0';
        }

        if( ! isset( $settings['messagesViewer'] ) ) {
            $settings['messagesViewer'] = '0';
        }

        if( ! isset( $settings['enableReactions'] ) ) {
            $settings['enableReactions'] = '0';
        }

        if( ! isset( $settings['enableReactionsPopup'] ) ) {
            $settings['enableReactionsPopup'] = '0';
        }

        if( ! isset( $settings['peepsoHeader'] ) ) {
            $settings['peepsoHeader'] = '0';
        }

        if ( ! isset( $settings['peepsoHovercard'] ) ) {
            $settings['peepsoHovercard'] = '1';
        }

        if( ! isset( $settings['bpForceMiniChat'] ) ) {
            $settings['bpForceMiniChat'] = '0';
        }

        if( ! isset( $settings['umForceMiniChat'] ) ) {
            $settings['umForceMiniChat'] = '0';
        }

        if( ! isset( $settings['psForceMiniChat'] ) ) {
            $settings['psForceMiniChat'] = '0';
        }

        if( ! isset( $settings['attachmentsAllowPhoto'] ) ) {
            $settings['attachmentsAllowPhoto'] = '0';
        }

        if( ! isset( $settings['bpFallback'] ) ) {
            $settings['bpFallback'] = '0';
        }

        if( ! isset( $settings['miniChatDisableSync'] ) ) {
            $settings['miniChatDisableSync'] = '0';
        }

        if( ! isset( $settings['pinnedThreads'] ) ) {
            $settings['pinnedThreads'] = '0';
        }

        if( ! isset( $settings['smileToEmoji'] ) ) {
            $settings['smileToEmoji'] = '1';
        }

        if( ! isset( $settings['emojiPicker'] ) ) {
            $settings['emojiPicker'] = '1';
        }

        if( ! isset( $settings['emojiSpriteDelivery'] ) || ! in_array( $settings['emojiSpriteDelivery'], array( 'cdn', 'self-hosted' ) ) ) {
            $settings['emojiSpriteDelivery'] = 'cdn';
        }

        if( ! isset( $settings['privacyEmbeds'] ) ) {
            $settings['privacyEmbeds'] = '0';
        }

        if( ! isset( $settings['privacyDeleteAttachments'] ) ) {
            $settings['privacyDeleteAttachments'] = '1';
        }

        if( ! isset( $settings['enableDrafts'] ) ) {
            $settings['enableDrafts'] = '0';
        }

        if( ! isset( $settings['bpAppPush'] ) ) {
            $settings['bpAppPush'] = '0';
        }

        if( ! isset( $settings['guestChat'] ) ) {
            $settings['guestChat'] = '0';
        }

        if( ! isset( $settings['guestUniqueNames'] ) ) {
            $settings['guestUniqueNames'] = '1';
        }

        foreach ( array( 'guestConfirmBeforeChat' => '0', 'guestCaptcha' => '0', 'guestPhotos' => '0', 'guestMoveOffer' => '1', 'guestDeleteConfirmed' => '0', 'profileName' => '0', 'profilePhoto' => '0' ) as $guest_key => $guest_default ) {
            if( ! isset( $settings[ $guest_key ] ) ) {
                $settings[ $guest_key ] = $guest_default;
            }
        }

        if( ! isset( $settings['guestNameField'] ) || ! in_array( $settings['guestNameField'], array( 'optional', 'required' ), true ) ) {
            $settings['guestNameField'] = 'optional';
        }

        if( ! isset( $settings['guestEmailField'] ) || ! in_array( $settings['guestEmailField'], array( 'off', 'optional', 'required' ), true ) ) {
            $settings['guestEmailField'] = 'off';
        }

        if( isset( $settings['guestDeleteInactiveDays'] ) ) {
            $settings['guestDeleteInactiveDays'] = max( 0, min( 3650, (int) $settings['guestDeleteInactiveDays'] ) );
        }

        if( ! isset( $settings['dokanIntegration'] ) ) {
            $settings['dokanIntegration'] = '0';
        }

        if( ! isset( $settings['MultiVendorXIntegration'] ) ) {
            $settings['MultiVendorXIntegration'] = '0';
        }

        if( ! isset( $settings['MultiVendorXHideTabWhenDisabled'] ) ) {
            $settings['MultiVendorXHideTabWhenDisabled'] = '0';
        }

        if( ! isset( $settings['wcVendorsIntegration'] ) ) {
            $settings['wcVendorsIntegration'] = '0';
        }

        if( ! isset( $settings['wcfmIntegration'] ) ) {
            $settings['wcfmIntegration'] = '0';
        }

        if( ! isset( $settings['wooCommerceIntegration'] ) ) {
            $settings['wooCommerceIntegration'] = '0';
        }

        if( ! isset( $settings['wooCommerceProductButton'] ) ) {
            $settings['wooCommerceProductButton'] = '0';
        }

        if( ! isset( $settings['wooCommerceOrderButton'] ) ) {
            $settings['wooCommerceOrderButton'] = '0';
        }

        if( ! isset( $settings['wooCommercePrePurchaseButton'] ) ) {
            $settings['wooCommercePrePurchaseButton'] = '0';
        }

        if( ! isset( $settings['wooCommerceMyAccountLink'] ) ) {
            $settings['wooCommerceMyAccountLink'] = '0';
        }

        if( ! isset( $settings['jetEngineAvatars'] ) ) {
            $settings['jetEngineAvatars'] = '0';
        }

        foreach ( array( 'bookingsAmelia', 'bookingsLatePoint', 'bookingsFluentBooking', 'bookingsSSA', 'bookingsWordPlus', 'bookingsCallPending', 'groupCallsBookings', 'groupAudioCallsBookings' ) as $booking_switch ) {
            if ( ! isset( $settings[ $booking_switch ] ) ) {
                $settings[ $booking_switch ] = '0';
            }
        }

        foreach ( array( 'bookingsGroupChats', 'bookingsWordPlusBook', 'bookingsWordPlusBookHeader', 'bookingsWordPlusBookPanel', 'bookingsWordPlusBookMini', 'bookingsWordPlusBookProfile', 'bookingsWordPlusBookVisitors' ) as $booking_switch ) {
            if ( ! isset( $settings[ $booking_switch ] ) ) {
                $settings[ $booking_switch ] = '1';
            }
        }

        if ( ! isset( $settings['bookingsCallMinutes'] ) ) {
            $settings['bookingsCallMinutes'] = 10;
        }

        if( ! isset( $settings['hivepressIntegration'] ) ) {
            $settings['hivepressIntegration'] = '0';
        }

        if( ! isset( $settings['hivepressMenuItem'] ) ) {
            $settings['hivepressMenuItem'] = '0';
        }

        if( ! isset( $settings['directoristIntegration'] ) ) {
            $settings['directoristIntegration'] = '0';
        }

        if( ! isset( $settings['directoristListingPageButton'] ) ) {
            $settings['directoristListingPageButton'] = '1';
        }

        if( ! isset( $settings['directoristListingCardButton'] ) ) {
            $settings['directoristListingCardButton'] = '0';
        }

        if( ! isset( $settings['directoristAuthorProfileButton'] ) ) {
            $settings['directoristAuthorProfileButton'] = '1';
        }

        if( ! isset( $settings['classifiedListingIntegration'] ) ) {
            $settings['classifiedListingIntegration'] = '0';
        }

        if( ! isset( $settings['classifiedListingListingPageButton'] ) ) {
            $settings['classifiedListingListingPageButton'] = '1';
        }

        if( ! isset( $settings['classifiedListingListingCardButton'] ) ) {
            $settings['classifiedListingListingCardButton'] = '0';
        }

        if( ! isset( $settings['classifiedListingAuthorProfileButton'] ) ) {
            $settings['classifiedListingAuthorProfileButton'] = '1';
        }

        if( ! isset( $settings['classifiedListingDashboardTab'] ) ) {
            $settings['classifiedListingDashboardTab'] = '1';
        }

        if( ! isset( $settings['classifiedListingHeaderButton'] ) ) {
            $settings['classifiedListingHeaderButton'] = '0';
        }

        if( ! isset( $settings['directoristDashboardTab'] ) ) {
            $settings['directoristDashboardTab'] = '1';
        }

        if( ! isset( $settings['geodirIntegration'] ) ) {
            $settings['geodirIntegration'] = '0';
        }

        if( ! isset( $settings['geodirSingleListingButton'] ) ) {
            $settings['geodirSingleListingButton'] = '1';
        }

        if( ! isset( $settings['motorsIntegration'] ) ) {
            $settings['motorsIntegration'] = '0';
        }

        if( ! isset( $settings['motorsSingleListingButton'] ) ) {
            $settings['motorsSingleListingButton'] = '1';
        }

        if( ! isset( $settings['motorsListingCardButton'] ) ) {
            $settings['motorsListingCardButton'] = '1';
        }

        if( ! isset( $settings['motorsDealerProfileButton'] ) ) {
            $settings['motorsDealerProfileButton'] = '1';
        }

        if( ! isset( $settings['motorsDashboardTab'] ) ) {
            $settings['motorsDashboardTab'] = '1';
        }

        if( ! isset( $settings['learnPressIntegration'] ) ) {
            $settings['learnPressIntegration'] = '0';
        }

        if( ! isset( $settings['learnPressGroupChat'] ) ) {
            $settings['learnPressGroupChat'] = '0';
        }

        if( ! isset( $settings['learnPressProfileTab'] ) ) {
            $settings['learnPressProfileTab'] = '0';
        }

        if( ! isset( $settings['learnPressInstructorPMButton'] ) ) {
            $settings['learnPressInstructorPMButton'] = '0';
        }

        if( ! isset( $settings['tutorLmsIntegration'] ) ) {
            $settings['tutorLmsIntegration'] = '0';
        }

        if( ! isset( $settings['tutorLmsMessageButton'] ) ) {
            $settings['tutorLmsMessageButton'] = '0';
        }

        if( ! isset( $settings['tutorLmsInstructorPMButton'] ) ) {
            $settings['tutorLmsInstructorPMButton'] = '0';
        }

        if( ! isset( $settings['tutorLmsStudentPMButton'] ) ) {
            $settings['tutorLmsStudentPMButton'] = '0';
        }

        if( ! isset( $settings['tutorLmsGroupChat'] ) ) {
            $settings['tutorLmsGroupChat'] = '0';
        }

        if( ! isset( $settings['tutorLmsDashboardTab'] ) ) {
            $settings['tutorLmsDashboardTab'] = '0';
        }

        if( ! isset( $settings['learnDashIntegration'] ) ) {
            $settings['learnDashIntegration'] = '0';
        }

        if( ! isset( $settings['learnDashMessageButton'] ) ) {
            $settings['learnDashMessageButton'] = '1';
        }

        if( ! isset( $settings['learnDashCourseGroupChat'] ) ) {
            $settings['learnDashCourseGroupChat'] = '0';
        }

        if( ! isset( $settings['learnDashGroupChat'] ) ) {
            $settings['learnDashGroupChat'] = '0';
        }

        if( ! isset( $settings['learnDashInstructorRoleProfileButton'] ) ) {
            $settings['learnDashInstructorRoleProfileButton'] = '0';
        }

        if( ! isset( $settings['masterStudyIntegration'] ) ) {
            $settings['masterStudyIntegration'] = '0';
        }

        if( ! isset( $settings['masterStudyMessageButton'] ) ) {
            $settings['masterStudyMessageButton'] = '0';
        }

        if( ! isset( $settings['masterStudyInstructorPMButton'] ) ) {
            $settings['masterStudyInstructorPMButton'] = '0';
        }

        if( ! isset( $settings['masterStudyGroupChat'] ) ) {
            $settings['masterStudyGroupChat'] = '0';
        }

        if( ! isset( $settings['masterStudyStudentPMButton'] ) ) {
            $settings['masterStudyStudentPMButton'] = '0';
        }

        if( ! isset( $settings['masterStudyAccountTab'] ) ) {
            $settings['masterStudyAccountTab'] = '0';
        }

        if( ! isset( $settings['masterStudyDisableNativeMessages'] ) ) {
            $settings['masterStudyDisableNativeMessages'] = isset( $settings['masterStudyHideNativeMessages'] ) ? $settings['masterStudyHideNativeMessages'] : '0';
        }

        if( ! isset( $settings['redirectUnlogged'] ) ) {
            $settings['redirectUnlogged'] = '0';
        }

        if( ! isset( $settings['wpJobManagerIntegration'] ) ) {
            $settings['wpJobManagerIntegration'] = '0';
        }

        if( ! isset( $settings['deleteMessagesOnUserDelete'] ) ){
            $settings['deleteMessagesOnUserDelete'] = '0';
        }

        if( ! isset( $settings['encryptionLocal'] ) ) {
            $settings['encryptionLocal'] = '0';
        }

        if( ! isset( $settings['e2eEncryption'] ) ) {
            $settings['e2eEncryption'] = '0';
        }

        if( ! isset( $settings['e2eDefault'] ) ) {
            $settings['e2eDefault'] = '0';
        }

        if( ! isset( $settings['e2eForceSend'] ) ) {
            $settings['e2eForceSend'] = '0';
        }

        if( ! isset( $settings['e2eAllowGuests'] ) ) {
            $settings['e2eAllowGuests'] = '0';
        }

        if( ! isset( $settings['deleteMethod'] ) || $settings['deleteMethod'] !== 'replace' ) {
            $settings['deleteMethod'] = 'delete';
        }

        if( ! isset( $settings['pinnedMessages'] ) ) {
            $settings['pinnedMessages'] = '0';
        }

        if( ! isset( $settings['privateReplies'] ) ) {
            $settings['privateReplies'] = '0';
        }

        if( ! isset( $settings['enableForwardMessages'] ) ) {
            $settings['enableForwardMessages'] = '0';
        }

        if( ! isset( $settings['forwardMessagesAttribution'] ) ) {
            $settings['forwardMessagesAttribution'] = '0';
        }

        if( ! isset( $settings['messagesPremoderation'] ) ) {
            $settings['messagesPremoderation'] = '0';
        }

        if( ! isset( $settings['mentionsForceNotifications'] ) ) {
            $settings['mentionsForceNotifications'] = '0';
        }

        foreach ( array( 'notifyLevelGroupThreads', 'notifyLevelGroups', 'notifyLevelCourses', 'notifyLevelBookings' ) as $level_key ) {
            if( ! isset( $settings[ $level_key ] ) || ! in_array( $settings[ $level_key ], array( 'all', 'mentions', 'none' ), true ) ) {
                $settings[ $level_key ] = isset( $this->settings[ $level_key ] ) && in_array( $this->settings[ $level_key ], array( 'all', 'mentions', 'none' ), true ) ? $this->settings[ $level_key ] : 'all';
            }
        }

        if( ! isset( $settings['emailScopeDefault'] ) || ! in_array( $settings['emailScopeDefault'], array( 'all', 'direct', 'off' ), true ) ) {
            $settings['emailScopeDefault'] = isset( $this->settings['emailScopeDefault'] ) && in_array( $this->settings['emailScopeDefault'], array( 'all', 'direct', 'off' ), true ) ? $this->settings['emailScopeDefault'] : 'all';
        }

        if( ! isset( $settings['emailContent'] ) || ! in_array( $settings['emailContent'], array( 'full', 'senders', 'notice' ), true ) ) {
            $settings['emailContent'] = isset( $this->settings['emailContent'] ) && in_array( $this->settings['emailContent'], array( 'full', 'senders', 'notice' ), true ) ? $this->settings['emailContent'] : 'full';
        }

        if( ! isset( $settings['mentionAllPermission'] ) || ! in_array( $settings['mentionAllPermission'], array( 'nobody', 'moderators', 'everyone' ), true ) ) {
            $settings['mentionAllPermission'] = isset( $this->settings['mentionAllPermission'] ) && in_array( $this->settings['mentionAllPermission'], array( 'nobody', 'moderators', 'everyone' ), true ) ? $this->settings['mentionAllPermission'] : 'moderators';
        }

        foreach ( array( 'groupCallsLocalRecord', 'groupCallsLocalScreenshot', 'groupAudioCallsLocalRecord', 'groupAudioCallsLocalScreenshot' ) as $local_key ) {
            if( ! isset( $settings[ $local_key ] ) || ! in_array( $settings[ $local_key ], array( 'nobody', 'moderators', 'everyone' ), true ) ) {
                $settings[ $local_key ] = isset( $this->settings[ $local_key ] ) && in_array( $this->settings[ $local_key ], array( 'nobody', 'moderators', 'everyone' ), true ) ? $this->settings[ $local_key ] : 'moderators';
            }
        }

        if( ! isset( $settings['callsLocalCaptureTell'] ) || ! in_array( $settings['callsLocalCaptureTell'], array( 'none', 'recording', 'all', 'ask' ), true ) ) {
            $settings['callsLocalCaptureTell'] = isset( $this->settings['callsLocalCaptureTell'] ) && in_array( $this->settings['callsLocalCaptureTell'], array( 'none', 'recording', 'all', 'ask' ), true ) ? $this->settings['callsLocalCaptureTell'] : 'recording';
        }

        if( ! isset( $settings['callsMissingBackground'] ) || ! in_array( $settings['callsMissingBackground'], array( 'hold', 'tell' ), true ) ) {
            $settings['callsMissingBackground'] = isset( $this->settings['callsMissingBackground'] ) && $this->settings['callsMissingBackground'] === 'tell' ? 'tell' : 'hold';
        }

        if( ! isset( $settings['groupCallAlerts'] ) ) {
            $settings['groupCallAlerts'] = '0';
        }

        if( isset( $settings['groupCallAlertsCooldown'] ) ) {
            $settings['groupCallAlertsCooldown'] = min( 1440, max( 0, intval( $settings['groupCallAlertsCooldown'] ) ) );
        }

        if( isset( $settings['groupCallAlertsUserLimit'] ) ) {
            $settings['groupCallAlertsUserLimit'] = min( 100, max( 0, intval( $settings['groupCallAlertsUserLimit'] ) ) );
        }

        $notify_defaults = array( 'notifyLevelGroupThreads', 'notifyLevelGroups', 'notifyLevelCourses', 'notifyLevelBookings', 'emailScopeDefault' );

        foreach ( $notify_defaults as $notify_key ) {
            if( isset( $this->settings[ $notify_key ] ) && $this->settings[ $notify_key ] !== $settings[ $notify_key ] ) {
                update_option( 'better_messages_notify_defaults_changed_at', gmdate( 'Y-m-d H:i:s' ), false );
                break;
            }
        }

        if( ! isset( $settings['emailUnsubscribeLink'] ) ) {
            $settings['emailUnsubscribeLink'] = '0';
        }

        if( ! isset( $settings['badWordsSkipAdmins'] ) ) {
            $settings['badWordsSkipAdmins'] = '0';
        }

        if( ! isset( $settings['voiceTranscription'] ) ) {
            $settings['voiceTranscription'] = '0';
        }

        if( ! isset( $settings['voiceTranscriptionAuto'] ) ) {
            $settings['voiceTranscriptionAuto'] = '0';
        }

        foreach( array( 'aiFailureEmails', 'aiFailureGroupNotice' ) as $ai_switch ){
            if( ! isset( $settings[ $ai_switch ] ) ) {
                $settings[ $ai_switch ] = isset( $this->settings[ $ai_switch ] ) ? $this->settings[ $ai_switch ] : '1';
            }

            $settings[ $ai_switch ] = '0' === (string) $settings[ $ai_switch ] ? '0' : '1';
        }

        foreach( array( 'aiBadge', 'aiDisclosureLine', 'aiLateRetry' ) as $ai_switch ){
            if( ! isset( $settings[ $ai_switch ] ) ) {
                $settings[ $ai_switch ] = isset( $this->settings[ $ai_switch ] ) ? $this->settings[ $ai_switch ] : '0';
            }

            $settings[ $ai_switch ] = '1' === (string) $settings[ $ai_switch ] ? '1' : '0';
        }

        $settings['aiMonthlyCap'] = isset( $settings['aiMonthlyCap'] ) ? $settings['aiMonthlyCap'] : ( isset( $this->settings['aiMonthlyCap'] ) ? $this->settings['aiMonthlyCap'] : '' );
        $settings['aiMonthlyCap'] = is_numeric( $settings['aiMonthlyCap'] ) && (float) $settings['aiMonthlyCap'] > 0 ? (string) round( (float) $settings['aiMonthlyCap'], 2 ) : '';

        $account_caps = isset( $settings['aiAccountCaps'] ) ? $settings['aiAccountCaps'] : ( isset( $this->settings['aiAccountCaps'] ) ? $this->settings['aiAccountCaps'] : array() );
        $settings['aiAccountCaps'] = array();

        if( is_array( $account_caps ) ){
            foreach( $account_caps as $account_id => $amount ){
                $account_id = (string) $account_id;

                if( preg_match( '/^(c\d{1,9}|site:[a-z0-9_\-]{1,20})$/', $account_id ) && is_numeric( $amount ) && (float) $amount > 0 ){
                    $settings['aiAccountCaps'][ $account_id ] = (string) round( (float) $amount, 2 );
                }
            }
        }

        $settings['aiDisclosureText'] = isset( $settings['aiDisclosureText'] ) ? sanitize_text_field( wp_unslash( (string) $settings['aiDisclosureText'] ) ) : '';

        if( function_exists( 'mb_substr' ) ){
            $settings['aiDisclosureText'] = mb_substr( $settings['aiDisclosureText'], 0, 120 );
        }

        $settings['emailSubject'] = isset( $settings['emailSubject'] ) ? trim( sanitize_text_field( wp_unslash( (string) $settings['emailSubject'] ) ) ) : '';
        $settings['emailSubject'] = function_exists( 'mb_substr' ) ? mb_substr( $settings['emailSubject'], 0, 200 ) : substr( $settings['emailSubject'], 0, 200 );

        if( ! isset( $settings['aiFailureEmailsTo'] ) ){
            $settings['aiFailureEmailsTo'] = '';
        }

        if( isset( $settings['voiceTranscriptionLanguage'] ) ) {
            $lang = strtolower( trim( $settings['voiceTranscriptionLanguage'] ) );
            if ( $lang !== '' && $lang !== 'auto' && ! preg_match( '/^[a-z]{2,3}$/', $lang ) ) {
                $lang = '';
            }
            if ( $lang === 'auto' ) {
                $lang = '';
            }
            $settings['voiceTranscriptionLanguage'] = $lang;
        }

        if( ! isset( $settings['locationRestrictRoles'] ) ) {
            $settings['locationRestrictRoles'] = [];
        }

        if( ! isset( $settings['pollsRestrictRoles'] ) ) {
            $settings['pollsRestrictRoles'] = [];
        }

        if( ! isset( $settings['scheduledRestrictRoles'] ) ) {
            $settings['scheduledRestrictRoles'] = [];
        }

        if( ! isset( $settings['transcriptRestrictRoles'] ) ) {
            $settings['transcriptRestrictRoles'] = [];
        }

        if( ! isset( $settings['plannedCallsRoles'] ) ) {
            $settings['plannedCallsRoles'] = [];
        }

        if( ! isset( $settings['transcriptKinds'] ) || ! is_array( $settings['transcriptKinds'] ) ) {
            $settings['transcriptKinds'] = [];
        }

        $settings['transcriptKinds'] = array_values( array_intersect( array_map( 'strval', $settings['transcriptKinds'] ), Better_Messages_Transcripts::KINDS ) );

        if( ! isset( $settings['locationPrecision'] ) || ! in_array( (string) $settings['locationPrecision'], ['0', '4', '3', '2'], true ) ) {
            $settings['locationPrecision'] = '0';
        }

        if( ! isset( $settings['locationOpenIn'] ) || ! in_array( $settings['locationOpenIn'], ['osm', 'google', 'apple'], true ) ) {
            $settings['locationOpenIn'] = 'osm';
        }

        foreach( [ 'locationTileUrl', 'locationGeocoderUrl', 'locationNearbyUrl' ] as $location_key ) {
            $location_url = isset( $settings[ $location_key ] ) ? trim( (string) $settings[ $location_key ] ) : '';

            if( ! preg_match( '#^https?://#i', $location_url ) ) {
                $location_url = $this->defaults[ $location_key ];
            }

            $settings[ $location_key ] = $location_url;
        }

        $settings['locationGeocoderUrl'] = untrailingslashit( $settings['locationGeocoderUrl'] );

        $location_zooms = [
            'locationMaxZoom'      => [ 1, 22, 19 ],
            'locationDefaultZoom'  => [ 1, 22, 14 ],
            'locationSelectedZoom' => [ 1, 22, 16 ],
            'locationBubbleZoom'   => [ 1, 22, 15 ],
            'locationSearchLimit'  => [ 1, 40, 8 ],
            'locationNearbyRadius' => [ 50, 5000, 400 ],
        ];

        foreach( $location_zooms as $location_key => $location_range ) {
            list( $location_min, $location_max, $location_default ) = $location_range;
            $location_value = isset( $settings[ $location_key ] ) && $settings[ $location_key ] !== ''
                ? (int) $settings[ $location_key ]
                : $location_default;

            $settings[ $location_key ] = max( $location_min, min( $location_max, $location_value ) );
        }

        $location_coords = [ 'locationDefaultLat' => 90, 'locationDefaultLng' => 180 ];

        foreach( $location_coords as $location_key => $location_bound ) {
            $location_value = isset( $settings[ $location_key ] ) ? (float) $settings[ $location_key ] : 0;

            if( ! is_finite( $location_value ) || abs( $location_value ) > $location_bound ) {
                $location_value = (float) $this->defaults[ $location_key ];
            }

            $settings[ $location_key ] = (string) round( $location_value, 6 );
        }

        if( ! isset( $settings['sidebarCompactMode'] ) || ! in_array( $settings['sidebarCompactMode'], ['auto', 'always_compact', 'always_expanded'], true ) ) {
            $settings['sidebarCompactMode'] = 'auto';
        }

        if( ! isset( $settings['pushNotificationsLogic'] ) || ! in_array( $settings['pushNotificationsLogic'], ['offline', 'unread'], true ) ) {
            $settings['pushNotificationsLogic'] = 'offline';
        }

        foreach( array( 'pushShowName', 'pushShowPhoto', 'pushShowConversation', 'pushShowText', 'pushEncryption' ) as $push_item ) {
            $settings[ $push_item ] = isset( $settings[ $push_item ] ) ? ( '1' === (string) $settings[ $push_item ] ? '1' : '0' ) : $this->defaults[ $push_item ];
        }

        if( ! isset( $settings['modernLayout'] ) || ! in_array( $settings['modernLayout'], ['left', 'right', 'leftAll'], true ) ) {
            $settings['modernLayout'] = 'left';
        }

        if( ! isset( $settings['deletedBehaviour'] ) || ! in_array( $settings['deletedBehaviour'], ['ignore', 'include'], true ) ) {
            $settings['deletedBehaviour'] = 'ignore';
        }

        if( ! isset( $settings['unreadCounter'] ) || ! in_array( $settings['unreadCounter'], ['messages', 'conversations'], true ) ) {
            $settings['unreadCounter'] = 'messages';
        }

        if( ! isset( $settings['onsitePosition'] ) || ! in_array( $settings['onsitePosition'], ['left', 'right'], true ) ) {
            $settings['onsitePosition'] = 'right';
        }

        if( ! isset( $settings['tabFaviconType'] ) || ! in_array( $settings['tabFaviconType'], ['count', 'dot'], true ) ) {
            $settings['tabFaviconType'] = 'count';
        }

        if( ! isset( $settings['tabFaviconShape'] ) || ! in_array( $settings['tabFaviconShape'], ['round', 'square'], true ) ) {
            $settings['tabFaviconShape'] = 'round';
        }

        if( ! isset( $settings['tabFaviconPosition'] ) || ! in_array( $settings['tabFaviconPosition'], ['top-right', 'top-left', 'bottom-right', 'bottom-left'], true ) ) {
            $settings['tabFaviconPosition'] = 'top-right';
        }

        if( ! isset( $settings['mobilePopupLocation'] ) || ! in_array( $settings['mobilePopupLocation'], ['left', 'right'], true ) ) {
            $settings['mobilePopupLocation'] = 'right';
        }

        if( ! isset( $settings['mobileOnsiteLocation'] ) || ! in_array( $settings['mobileOnsiteLocation'], ['auto', 'top', 'bottom'], true ) ) {
            $settings['mobileOnsiteLocation'] = 'auto';
        }

        if( ! isset( $settings['giphyContentRating'] ) || ! in_array( $settings['giphyContentRating'], ['g', 'pg', 'pg-13', 'r'], true ) ) {
            $settings['giphyContentRating'] = 'g';
        }

        if ( isset( $settings['gifsProvider'] ) && ! in_array( $settings['gifsProvider'], [ '', 'giphy', 'klipy', 'disabled' ], true ) ) {
            $settings['gifsProvider'] = '';
        }

        if ( isset( $settings['stickersProvider'] ) && ! in_array( $settings['stickersProvider'], [ '', 'builtin', 'stipop', 'disabled' ], true ) ) {
            $settings['stickersProvider'] = '';
        }

        $wc_product_placements = ['before_summary', 'before_add_to_cart', 'after_add_to_cart', 'after_summary', 'manual'];
        if( ! isset( $settings['wooCommerceProductButtonPlacement'] ) || ! in_array( $settings['wooCommerceProductButtonPlacement'], $wc_product_placements, true ) ) {
            $settings['wooCommerceProductButtonPlacement'] = 'before_summary';
        }

        $wc_order_placements = ['before_order_table', 'after_order_table', 'after_customer_details', 'manual'];
        if( ! isset( $settings['wooCommerceOrderButtonPlacement'] ) || ! in_array( $settings['wooCommerceOrderButtonPlacement'], $wc_order_placements, true ) ) {
            $settings['wooCommerceOrderButtonPlacement'] = 'after_order_table';
        }

        $wc_cart_placements = ['before_cart', 'after_cart_table', 'cart_collaterals', 'proceed_to_checkout', 'after_cart', 'manual'];
        if( ! isset( $settings['wooCommercePrePurchaseCartPlacement'] ) || ! in_array( $settings['wooCommercePrePurchaseCartPlacement'], $wc_cart_placements, true ) ) {
            $settings['wooCommercePrePurchaseCartPlacement'] = 'after_cart_table';
        }

        $wc_checkout_placements = ['before_form', 'before_order_summary', 'after_order_summary', 'after_form', 'manual'];
        if( ! isset( $settings['wooCommercePrePurchaseCheckoutPlacement'] ) || ! in_array( $settings['wooCommercePrePurchaseCheckoutPlacement'], $wc_checkout_placements, true ) ) {
            $settings['wooCommercePrePurchaseCheckoutPlacement'] = 'after_order_summary';
        }

        if( ! isset( $settings['emailTemplateSource'] ) || ! in_array( $settings['emailTemplateSource'], ['buddypress', 'custom'] ) ) {
            $settings['emailTemplateSource'] = 'buddypress';
        }

        if( ! isset( $settings['emailTemplateMode'] ) || ! in_array( $settings['emailTemplateMode'], ['simple', 'custom'] ) ) {
            $settings['emailTemplateMode'] = 'simple';
        }

        if( ! isset( $settings['restrictRoleType'] ) || $settings['restrictRoleType'] !== 'disallow' ) {
            $settings['restrictRoleType'] = 'allow';
        }

        $points_systems = ['none', 'mycred', 'gamipress'];
        if ( class_exists( 'Better_Messages_Points' ) ) {
            $points_systems = array_merge( ['none'], array_keys( Better_Messages_Points::providers() ) );
        }
        $settings['pointsAgreementPolicy'] = $this->settings['pointsAgreementPolicy'] ?? [];
        if ( class_exists( 'Better_Messages_Points_Agreements', false ) &&
             Better_Messages_Points_Agreements::needs_review( $settings['pointsSystem'] ?? 'none' ) ) {
            $settings['pointsSystem'] = $this->settings['pointsSystem'] ?? 'none';
        }
        $points_systems[] = $this->settings['pointsSystem'] ?? 'none';
        if( ! isset( $settings['pointsSystem'] ) || ! in_array( $settings['pointsSystem'], $points_systems, true ) ) {
            $settings['pointsSystem'] = 'none';
        }

        if( ! isset( $settings['voiceMessagesAutoDeleteMode'] ) || ! in_array( $settings['voiceMessagesAutoDeleteMode'], ['complete', 'replace'], true ) ) {
            $settings['voiceMessagesAutoDeleteMode'] = 'complete';
        }

        if( ! isset( $settings['videoMessagesShape'] ) || ! in_array( $settings['videoMessagesShape'], ['round', 'square'], true ) ) {
            $settings['videoMessagesShape'] = 'round';
        }

        if( ! isset( $settings['videoMessagesAutoDeleteMode'] ) || ! in_array( $settings['videoMessagesAutoDeleteMode'], ['complete', 'replace'], true ) ) {
            $settings['videoMessagesAutoDeleteMode'] = 'complete';
        }

        if( ! isset( $settings['FCphoneIconPlace'] ) || ! in_array( $settings['FCphoneIconPlace'], ['bottom', 'header', 'both'], true ) ) {
            $settings['FCphoneIconPlace'] = 'bottom';
        }

        if( ! isset( $settings['FCheaderIconPosition'] ) || ! in_array( $settings['FCheaderIconPosition'], ['start', 'end'], true ) ) {
            $settings['FCheaderIconPosition'] = 'end';
        }

        $group_call_choices = [
            'groupCallMinutesUnit' => [ 'people', 'call' ],
            'groupCallQuotaEnds'   => [ 'finish', 'refuse', 'end' ],
            'groupCallLimitsRooms' => [ 'none', 'people', 'all' ],
            'plannedCalls'         => [ '0', '1' ],
            'plannedCallsModerators' => [ '0', '1' ],
            'plannedCallsReminder' => [ '1', '0' ],
            'plannedCallsEnd'      => [ 'continue', 'end' ],
        ];

        foreach ( $group_call_choices as $key => $choices ) {
            if ( ! isset( $settings[ $key ] ) || ! in_array( $settings[ $key ], $choices, true ) ) {
                $settings[ $key ] = $choices[0];
            }
        }

        if( ! isset( $settings['suggestedConversations'] ) ) {
            $settings['suggestedConversations'] = [];
        } else {
            $settings['suggestedConversations'] = array_map('intval', $settings['suggestedConversations']);
        }

        $settings['wooCommerceProductSupportUser']     = isset( $settings['wooCommerceProductSupportUser'] ) ? (int) $settings['wooCommerceProductSupportUser'] : 0;
        $settings['wooCommerceOrderSupportUser']       = isset( $settings['wooCommerceOrderSupportUser'] ) ? (int) $settings['wooCommerceOrderSupportUser'] : 0;
        $settings['wooCommercePrePurchaseSupportUser'] = isset( $settings['wooCommercePrePurchaseSupportUser'] ) ? (int) $settings['wooCommercePrePurchaseSupportUser'] : 0;
        $settings['bookingsSupportUser']               = isset( $settings['bookingsSupportUser'] ) ? (int) $settings['bookingsSupportUser'] : 0;

        $links_allowed = [
            'restrictBadWordsList',
            'locationTileAttribution',
            'restrictCallsMessage',
            'restrictNewThreadsMessage',
            'restrictNewRepliesMessage',
            'restrictViewMessagesMessage',
            'rateLimitReplyMessage',
            'rateLimitNewThreadMessage',
            'myCredNewMessageChargeMessage',
            'restrictRoleMessage',
            'myCredNewThreadChargeMessage',
            'myCredCallPricingStartMessage',
            'myCredCallPricingEndMessage',
            'GamiPressNewMessageChargeMessage',
            'GamiPressNewThreadChargeMessage',
            'GamiPressCallPricingStartMessage',
            'GamiPressCallPricingEndMessage',
            'pointsNewMessageChargeMessage',
            'pointsNewThreadChargeMessage',
            'pointsCallPricingStartMessage',
            'pointsCallPricingEndMessage',
            'guestConsentText'
        ];

        $word_lists = [ 'badWordsList', 'badWordsHoldList' ];

        $textareas = [ 'messagesModerationNotificationEmails', 'aiFailureEmailsTo','voiceTranscriptionPrompt', 'aiModerationCustomRules', 'aiModerationSiteContext', 'spamLinksAllowed' ];

        $html_fields = [ 'emailCustomHtml' ];

        $svg_icon_fields = [
            'bubbleIcon',
            'widgetIconMessages',
            'widgetIconFriends',
            'widgetIconGroups',
            'widgetIconAIBots',
            'widgetIconChatRooms',
            'widgetIconUsers',
            'widgetIconCourses',
            'mobileButtonIcon',
            'FCmenuIcon'
        ];

        $int_only = [
            'thread_interval'           => 1,
            'site_interval'             => 1,
            'attachmentsRetention'      => 0,
            'callRequestTimeLimit'      => 10,
            'fixedHeaderHeight'         => 0,
            'messagesHeight'            => 200,
            'messagesMinHeight'         => 100,
            'sideThreadsWidth'          => 320,
            'sidebarCompactBreakpoint'  => 0,
            'sidebarHideBreakpoint'     => 0,
            'mobilePopupLocationBottom' => 0,
            'rateLimitNewThread'        => 0,
            'notificationsInterval'     => 0,
            'notificationsOfflineDelay' => 0,
            'groupCallAlertsCooldown'   => 0,
            'groupCallAlertsUserLimit'  => 0,
            'notificationSound'         => 0,
            'notificationSoundId'       => 0,
            'sentSound'                 => 0,
            'sentSoundId'               => 0,
            'callSound'                 => 0,
            'callSoundId'               => 0,
            'dialingSound'              => 0,
            'dialingSoundId'            => 0,
            'groupCallSound'            => 0,
            'groupCallSoundId'          => 0,
            'modernBorderRadius'        => 0,
            'attachmentsMaxSize'        => 1,
            'attachmentsMaxSizeImages'  => 0,
            'attachmentsMaxSizeVideos'  => 0,
            'attachmentsMaxSizeAudio'   => 0,
            'attachmentsMaxSizeOther'   => 0,
            'attachmentsMaxNumber'      => 0,
            'voiceMessagesMaxDuration'  => 0,
            'voiceMessagesAutoDelete'   => 0,
            'videoMessagesMaxDuration'  => 0,
            'videoMessagesAutoDelete'   => 0,
            'deleteOldMessages'         => 0,
            'autoAwayMinutes'           => 0,
            'badWordsKeepDays'          => 0,
            'emailLogoId'               => 0,
            'editMessageTimeLimit'      => 0,
            'maximumMessageLength'      => 0,
            'maxParticipants'           => 0,
            'spamNewDays'               => 0,
            'spamNewMessages'           => 0,
            'spamGuestsPerHour'         => 0,
            'spamGuestsPerAddress'      => 0,
            'spamDigestHours'           => 0,
            'bookingsCallMinutes'       => 0,
            'guestDeleteInactiveDays'   => 0,
        ];

        $arrays = [
            'rateLimitReply',
            'restrictRoleBlock',
            'locationRestrictRoles',
            'pollsRestrictRoles',
            'scheduledRestrictRoles',
            'transcriptRestrictRoles',
            'plannedCallsRoles',
            'transcriptKinds',
            'aiTranslationRoles',
            'invisibleModeRoles',
            'myCredNewMessageCharge',
            'myCredNewMessageChargeTypes',
            'myCredNewThreadCharge',
            'myCredNewThreadChargeTypes',
            'myCredCallPricing',
            'GamiPressNewMessageCharge',
            'GamiPressNewMessageChargeTypes',
            'GamiPressNewThreadCharge',
            'GamiPressNewThreadChargeTypes',
            'GamiPressCallPricing',
            'pointsNewMessageCharge',
            'pointsNewMessageChargeTypes',
            'pointsNewThreadCharge',
            'pointsNewThreadChargeTypes',
            'pointsCallPricing',
            'reactionsEmojies',
            'suggestedConversations',
            'messagesPremoderationRolesNewConv',
            'messagesPremoderationRolesReplies',
            'stickerPacksSummary',
            'spamRules'
        ];

        foreach ( $settings as $key => $value ) {

            if ( $key === 'customTabs' ) {
                $this->settings[$key] = Better_Messages_Navigation::sanitize_custom_tabs( $value );
            } else if ( $key === 'tabLabels' ) {
                $this->settings[$key] = Better_Messages_Navigation::sanitize_tab_labels( $value );
            } else if ( $key === 'roleListModes' ) {
                $this->settings[$key] = $this->sanitize_role_list_modes( $value );
            } else if ( $key === 'groupCallLimits' ) {
                $this->settings[$key] = $this->sanitize_group_call_limits( $value );
            } else if ( $key === 'aiAccountCaps' || $key === 'pointsAgreementPolicy' ) {
                $this->settings[$key] = is_array( $value ) ? $value : array();
            } else if ( $key === 'callReactionsPlacement' ) {
                $this->settings[$key] = self::call_reaction_placement( $value );
            } else if ( $key === 'callReactionsFrequency' ) {
                $this->settings[$key] = self::call_reaction_frequency( $value );
            } else if ( $key === 'callReactionsList' ) {
                $this->settings[$key] = self::sanitize_call_reactions( $value );
            } else if( in_array( $key, $arrays ) ){
                $this->settings[$key] = $this->sanitize_array_recursive( (array) $value );
            } else if ( is_array( $value ) ) {
                $this->settings[$key] = array();
                foreach ( $value as $val ) {
                    $this->settings[$key][] = sanitize_text_field( $val );
                }
            } else if ( in_array( $key, $html_fields ) ) {
                $this->settings[$key] = $value;
            } else if ( in_array( $key, $svg_icon_fields, true ) && is_string( $value ) && stripos( ltrim( $value ), '<svg' ) === 0 ) {
                $this->settings[$key] = $this->sanitize_svg( wp_unslash( $value ) );
            } else {
                if( in_array( $key, $word_lists, true ) ){
                    $this->settings[$key] = Better_Messages_Bad_Words::clean( $value );
                } else if( in_array( $key, $textareas ) ){
                    $this->settings[$key] = sanitize_textarea_field( $value );
                } else if ( in_array( $key, $links_allowed ) ) {
                    $this->settings[$key] = wp_kses( $value, 'user_description' );
                } else {
                    $this->settings[$key] = sanitize_text_field( $value );

                    if ( array_key_exists( $key, $int_only ) ) {
                        $intval = intval( $value );
                        if ( $intval <= $int_only[$key] ) {
                            $intval = $int_only[$key];
                        }
                        if ( $key === 'autoAwayMinutes' ) {
                            $intval = min( 240, $intval );
                        }
                        $this->settings[$key] = $intval;
                    }

                }

            }
        }

        foreach ( array( 'e2eUnlockPassword', 'e2eUnlockPasskey', 'e2eUnlockDevice' ) as $key ) {
            $this->settings[ $key ] = '1' === (string) $this->settings[ $key ] ? '1' : '0';
        }

        if ( $this->settings['e2eUnlockPassword'] !== '1' && $this->settings['e2eUnlockPasskey'] !== '1' ) {
            $this->settings['e2eUnlockPassword'] = '1';
        }

        $sounds_keys = [
            'notificationSound',
            'sentSound',
            'callSound',
            'dialingSound',
            'groupCallSound'
        ];

        foreach ( $sounds_keys as $key ) {
            $sound_id = isset( $this->settings[ $key . 'Id' ] ) ? (int) $this->settings[ $key . 'Id' ] : 0;

            if( $sound_id > 0 ){
                $attachment_url = wp_get_attachment_url( $sound_id );
                if( $attachment_url && str_ends_with( $attachment_url, '.mp3' ) ){
                    $this->settings[$key . 'Url'] = $attachment_url;
                } else {
                    $this->settings[$key . 'Id'] = 0;
                    $this->settings[$key . 'Url'] = '';
                }
            } else {
                $this->settings[$key . 'Id'] = 0;
                $this->settings[$key . 'Url'] = '';
            }
        }

        if( $this->settings['emailLogoId'] > 0 ){
            $attachment_url = wp_get_attachment_url( $this->settings['emailLogoId'] );
            if( $attachment_url && wp_attachment_is_image( $this->settings['emailLogoId'] ) ){
                $this->settings['emailLogoUrl'] = $attachment_url;
            } else {
                $this->settings['emailLogoId'] = 0;
                $this->settings['emailLogoUrl'] = '';
            }
        } else {
            $this->settings['emailLogoId'] = 0;
            $this->settings['emailLogoUrl'] = '';
        }

        if( isset( $this->settings['pointsBalanceUrl'] ) && ! empty( $this->settings['pointsBalanceUrl'] ) ){
            $this->settings['pointsBalanceUrl'] = esc_url_raw( $this->settings['pointsBalanceUrl'] );
        }

        $email_color_keys = ['emailPrimaryColor', 'emailBackgroundColor', 'emailContentBgColor', 'emailTextColor'];
        $email_color_defaults = [
            'emailPrimaryColor'     => '',
            'emailBackgroundColor'  => '#f4f4f5',
            'emailContentBgColor'   => '#ffffff',
            'emailTextColor'        => '#18181b'
        ];

        foreach ( $email_color_keys as $color_key ) {
            if( isset( $this->settings[$color_key] ) ){
                $color = $this->settings[$color_key];
                if( ! preg_match('/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/', $color) ){
                    $this->settings[$color_key] = $email_color_defaults[$color_key];
                }
            }
        }

        $tab_color_defaults = [
            'tabFaviconColor'     => '#e5383b',
            'tabFaviconTextColor' => '#ffffff'
        ];

        foreach ( $tab_color_defaults as $color_key => $color_default ) {
            if( ! isset( $this->settings[$color_key] ) || ! preg_match( '/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/', (string) $this->settings[$color_key] ) ){
                $this->settings[$color_key] = $color_default;
            }
        }

        if( isset( $this->settings['tabTitleSymbol'] ) ){
            $symbol = trim( sanitize_text_field( (string) $this->settings['tabTitleSymbol'] ) );
            $this->settings['tabTitleSymbol'] = function_exists( 'mb_substr' ) ? mb_substr( $symbol, 0, 8 ) : substr( $symbol, 0, 16 );
        }

        if( isset( $this->settings['emailCustomHtml'] ) && ! empty( $this->settings['emailCustomHtml'] ) ){
            $allow_all_css = function( $styles ) {
                return array_merge( $styles, array(
                    'mso-table-lspace', 'mso-table-rspace', 'mso-padding-alt',
                    '-webkit-font-smoothing', '-ms-text-size-adjust', '-webkit-text-size-adjust',
                    'Margin', 'Margin-bottom', 'Margin-top', 'Margin-left', 'Margin-right',
                ) );
            };
            add_filter( 'safe_style_css', $allow_all_css );
            add_filter( 'wp_kses_force_legacy_parser', '__return_true', 20 );

            $allowed_html = array_merge(
                wp_kses_allowed_html('post'),
                array(
                    'html'   => array( 'lang' => true, 'xmlns' => true ),
                    'head'   => array(),
                    'meta'   => array( 'name' => true, 'content' => true, 'http-equiv' => true, 'charset' => true ),
                    'title'  => array(),
                    'body'   => array( 'class' => true, 'style' => true ),
                    'style'  => array( 'type' => true ),
                    'link'   => array( 'rel' => true, 'href' => true, 'type' => true ),
                    'center' => array(),
                    'table'  => array( 'width' => true, 'border' => true, 'cellpadding' => true, 'cellspacing' => true, 'class' => true, 'style' => true, 'align' => true, 'bgcolor' => true, 'role' => true ),
                    'tr'     => array( 'class' => true, 'style' => true, 'align' => true, 'valign' => true, 'bgcolor' => true ),
                    'td'     => array( 'width' => true, 'class' => true, 'style' => true, 'align' => true, 'valign' => true, 'colspan' => true, 'rowspan' => true, 'bgcolor' => true ),
                    'th'     => array( 'width' => true, 'class' => true, 'style' => true, 'align' => true, 'valign' => true, 'colspan' => true, 'rowspan' => true, 'scope' => true ),
                    'thead'  => array(),
                    'tbody'  => array(),
                    'tfoot'  => array(),
                    'img'    => array( 'src' => true, 'alt' => true, 'width' => true, 'height' => true, 'class' => true, 'style' => true, 'border' => true ),
                )
            );
            $this->settings['emailCustomHtml'] = wp_kses( wp_unslash( $this->settings['emailCustomHtml'] ), $allowed_html );

            remove_filter( 'safe_style_css', $allow_all_css );
            remove_filter( 'wp_kses_force_legacy_parser', '__return_true', 20 );
        }

        $this->settings['bpProfileSlug'] = preg_replace('/\s+/', '', trim( $this->settings['bpProfileSlug'] ) );
        $this->settings['bpGroupSlug'] = preg_replace('/\s+/', '', trim( $this->settings['bpGroupSlug'] ) );

        if ( ! isset( $this->settings['bpProfileSlug'] ) || empty( $this->settings['bpProfileSlug'] ) || $this->settings['bpProfileSlug'] === 'messages' ) {
            $this->settings['bpProfileSlug'] = 'bp-messages';
        }

        if ( ! isset( $this->settings['bpGroupSlug'] ) || empty( $this->settings['bpGroupSlug'] ) ) {
            $this->settings['bpGroupSlug'] = 'bp-messages';
        }

        if ( ! isset( $this->settings['wooCommerceMessagesSlug'] ) ) {
            $this->settings['wooCommerceMessagesSlug'] = 'messages';
        }
        $this->settings['wooCommerceMessagesSlug'] = sanitize_title( $this->settings['wooCommerceMessagesSlug'] );
        if ( $this->settings['wooCommerceMessagesSlug'] === '' ) {
            $this->settings['wooCommerceMessagesSlug'] = 'messages';
        }

        if ( is_array( $this->settings['attachmentsFormats'] ) ) {
            $required_formats = array();
            if ( $this->settings['transcodingImageFormat'] !== 'original' ) {
                $required_formats = array_merge( $required_formats, array( 'jpg', 'jpeg', 'webp', 'avif' ) );
            }
            if ( $this->settings['transcodingVideoFormat'] !== 'original' ) {
                $required_formats = array_merge( $required_formats, array( 'mp4' ) );
            }
            foreach ( $required_formats as $fmt ) {
                if ( ! in_array( $fmt, $this->settings['attachmentsFormats'], true ) ) {
                    $this->settings['attachmentsFormats'][] = $fmt;
                }
            }
        }

        $this->settings['updateTime'] = time();

        wp_unschedule_hook('better_messages_send_notifications');

        if( isset( $this->settings['emailCustomHtml'] ) && ! empty( $this->settings['emailCustomHtml'] ) ){
            update_option( 'better-messages-email-custom-html', $this->settings['emailCustomHtml'], false );
        }
        $this->settings['emailCustomHtml'] = '';

        update_option( 'bp-better-chat-settings', $this->settings );
        $this->settings = $this->get_effective_settings();
        Better_Messages()->settings = $this->settings;
        do_action( 'bp_better_chat_settings_updated', $this->settings );

        update_option( 'bp-better-chat-settings-updated', true );

        $last_sync = get_option( 'bm_sync_user_roles_index_finish', false );
        if ( ! $last_sync ) {
            Better_Messages()->users->sync_all_users();
        }
    }

}
function Better_Messages_Options()
{
    return Better_Messages_Options::instance();
}
